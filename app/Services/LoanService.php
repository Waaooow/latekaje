<?php

namespace App\Services;

use App\Events\LoanActivityEvent;
use App\Models\AssetItem;
use App\Models\BulkStock;
use App\Models\Kit;
use App\Models\KitItem;
use App\Models\Loan;
use App\Models\LoanItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoanService
{
    /**
     * Resolusi 1x scan QR (Kamera HP maupun USB 2D Scanner):
     * Mendukung Kit Custom (1x scan), Unit Fisik Satuan, dan Wadah Pinjam Massal.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function resolveScanCode(string $rawCode): array
    {
        $code = trim($rawCode);

        if ($code === '') {
            throw ValidationException::withMessages([
                'scan' => 'Masukkan atau scan kode QR terlebih dahulu.',
            ]);
        }

        // 1. Cek Kit Custom (1x Scan)
        $kit = Kit::query()
            ->with(['location', 'items.assetItem.asset', 'items.assetItem.location', 'items.bulkStock.asset', 'items.bulkStock.location'])
            ->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])
            ->first();

        if ($kit) {
            if (! $kit->is_active) {
                throw ValidationException::withMessages([
                    'scan' => "Kit {$kit->code} ({$kit->name}) sedang nonaktif.",
                ]);
            }

            if ($kit->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'scan' => "Kit {$kit->code} ({$kit->name}) belum memiliki isi. Tambahkan unit/wadah di menu Kit Custom.",
                ]);
            }

            $entries = [];
            $issues = [];

            foreach ($kit->items as $kitItem) {
                if ($kitItem->item_type === KitItem::TYPE_UNIT) {
                    $unit = $kitItem->assetItem;
                    if (! $unit) {
                        $issues[] = 'Ada unit dalam kit yang sudah terhapus.';
                        continue;
                    }

                    $err = self::unitBorrowabilityError($unit);
                    if ($err !== null) {
                        $issues[] = "{$unit->nomor_seri_atau_qr}: {$err}";
                        continue;
                    }

                    $entries[] = [
                        'type' => LoanItem::TYPE_UNIT,
                        'id' => $unit->id,
                        'code' => $unit->nomor_seri_atau_qr,
                        'name' => $unit->asset?->nama_alat ?? 'Unit',
                        'qty' => 1,
                        'max_qty' => 1,
                        'requires_approval' => (bool) ($unit->asset?->requires_approval ?? false) || $kit->requires_approval,
                        'location' => trim(($unit->location?->label ?? '').($unit->storage_spot ? ' · '.$unit->storage_spot : '')),
                        'source_kit_id' => $kit->id,
                        'source_kit_code' => $kit->code,
                        'source_kit_name' => $kit->name,
                    ];
                } elseif ($kitItem->item_type === KitItem::TYPE_BULK) {
                    $bulk = $kitItem->bulkStock;
                    if (! $bulk) {
                        $issues[] = 'Ada wadah massal dalam kit yang sudah terhapus.';
                        continue;
                    }

                    $qty = max(1, (int) $kitItem->quantity);
                    if ((int) $bulk->available_qty < $qty) {
                        $issues[] = "{$bulk->label}: stok tersedia hanya {$bulk->available_qty} (butuh {$qty}).";
                        continue;
                    }

                    $entries[] = [
                        'type' => LoanItem::TYPE_BULK,
                        'id' => $bulk->id,
                        'code' => $bulk->container_qr,
                        'name' => $bulk->label ?: ($bulk->asset?->nama_alat ?? 'Wadah Massal'),
                        'qty' => $qty,
                        'max_qty' => (int) $bulk->available_qty,
                        'requires_approval' => (bool) ($bulk->asset?->requires_approval ?? false) || $kit->requires_approval,
                        'location' => trim(($bulk->location?->label ?? '').($bulk->storage_spot ? ' · '.$bulk->storage_spot : '')),
                        'source_kit_id' => $kit->id,
                        'source_kit_code' => $kit->code,
                        'source_kit_name' => $kit->name,
                    ];
                }
            }

            if ($issues !== []) {
                throw ValidationException::withMessages([
                    'scan' => "Kit {$kit->code} tidak lengkap / belum siap dipinjam: ".implode(' | ', $issues),
                ]);
            }

            return [
                'kind' => 'kit',
                'kit_id' => $kit->id,
                'code' => $kit->code,
                'name' => $kit->name,
                'requires_approval' => $kit->needsApproval(),
                'location' => trim(($kit->location?->label ?? '').($kit->storage_spot ? ' · '.$kit->storage_spot : '')),
                'entries' => $entries,
            ];
        }

        // 2. Cek Unit Fisik Satuan (QR atau S/N Pabrik)
        $unit = AssetItem::query()
            ->with(['asset', 'location', 'kitItem.kit'])
            ->whereRaw('LOWER(nomor_seri_atau_qr) = ?', [mb_strtolower($code)])
            ->orWhere(function ($q) use ($code): void {
                $q->whereNotNull('serial_number_pabrik')
                    ->whereRaw('LOWER(serial_number_pabrik) = ?', [mb_strtolower($code)]);
            })
            ->first();

        if ($unit) {
            $err = self::unitBorrowabilityError($unit);
            if ($err !== null) {
                throw ValidationException::withMessages([
                    'scan' => "{$unit->nomor_seri_atau_qr} — {$err}",
                ]);
            }

            return [
                'kind' => 'unit',
                'id' => $unit->id,
                'code' => $unit->nomor_seri_atau_qr,
                'name' => $unit->asset?->nama_alat ?? 'Unit',
                'spec' => $unit->asset?->spesifikasi ?? '',
                'qty' => 1,
                'max_qty' => 1,
                'requires_approval' => (bool) ($unit->asset?->requires_approval ?? false),
                'location' => trim(($unit->location?->label ?? '').($unit->storage_spot ? ' · '.$unit->storage_spot : '')),
                'in_kit_code' => $unit->kitItem?->kit?->code,
                'in_kit_name' => $unit->kitItem?->kit?->name,
            ];
        }

        // 3. Cek Wadah Pinjam Massal (BulkStock)
        $bulk = BulkStock::query()
            ->with(['asset', 'location'])
            ->whereRaw('LOWER(container_qr) = ?', [mb_strtolower($code)])
            ->first();

        if ($bulk) {
            if ((int) $bulk->available_qty <= 0) {
                throw ValidationException::withMessages([
                    'scan' => "Stok wadah {$bulk->label} ({$bulk->container_qr}) sedang habis (tersedia 0).",
                ]);
            }

            return [
                'kind' => 'bulk',
                'id' => $bulk->id,
                'code' => $bulk->container_qr,
                'name' => $bulk->label ?: ($bulk->asset?->nama_alat ?? 'Wadah Massal'),
                'qty' => 1,
                'max_qty' => (int) $bulk->available_qty,
                'requires_approval' => (bool) ($bulk->asset?->requires_approval ?? false),
                'location' => trim(($bulk->location?->label ?? '').($bulk->storage_spot ? ' · '.$bulk->storage_spot : '')),
            ];
        }

        throw ValidationException::withMessages([
            'scan' => "Kode QR \"{$code}\" tidak terdaftar sebagai Unit, Kit Custom, maupun Wadah Massal.",
        ]);
    }

    /**
     * Checkout Keranjang 1 Layar (Fase 3A):
     * Mencampur Unit Satuan + Kit Custom 1x Scan + Wadah Massal (qty) dalam 1 transaksi atomik,
     * tanpa PIN 6 digit, mendukung Harian vs PJBL, & ACC selektif alat kritis.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws ValidationException
     */
    public static function checkoutCart(array $payload, ?User $actor = null): Loan
    {
        $actor ??= auth()->user();

        $borrowerName = trim((string) ($payload['borrower_name'] ?? ''));
        $group = trim((string) ($payload['group'] ?? ''));
        $memberId = isset($payload['member_id']) && $payload['member_id'] !== '' ? (int) $payload['member_id'] : null;
        $code = isset($payload['code']) && trim((string) $payload['code']) !== '' ? trim((string) $payload['code']) : null;
        $loanType = ($payload['loan_type'] ?? Loan::TYPE_DAILY) === Loan::TYPE_LONG_TERM
            ? Loan::TYPE_LONG_TERM
            : Loan::TYPE_DAILY;
        $usageLocation = trim((string) ($payload['usage_location'] ?? ''));
        $purpose = trim((string) ($payload['purpose'] ?? ''));
        $rawDueAt = $payload['due_at'] ?? null;
        $dueAt = filled($rawDueAt) ? Carbon::parse((string) $rawDueAt) : null;
        $rawItems = is_array($payload['items'] ?? null) ? $payload['items'] : [];

        if ($borrowerName === '') {
            throw ValidationException::withMessages([
                'borrower_name' => 'Nama peminjam wajib diisi.',
            ]);
        }

        if ($group === '') {
            throw ValidationException::withMessages([
                'group' => 'Grup / Kelas peminjam wajib dipilih.',
            ]);
        }

        if ($rawItems === []) {
            throw ValidationException::withMessages([
                'items' => 'Keranjang masih kosong. Scan minimal 1 Unit, Kit, atau Wadah Massal.',
            ]);
        }

        if ($loanType === Loan::TYPE_LONG_TERM) {
            if (! $dueAt || $dueAt->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages([
                    'due_at' => 'Peminjaman Jangka Panjang (PJBL) wajib mengisi estimasi tanggal kembali di masa depan.',
                ]);
            }

            if ($usageLocation === '') {
                throw ValidationException::withMessages([
                    'usage_location' => 'Peminjaman Jangka Panjang (PJBL) wajib mengisi lokasi pemakaian sementara.',
                ]);
            }
        }

        $checkoutMode = $actor?->isBorrower() ? 'mandiri' : 'petugas';
        $canAutoApprove = (bool) ($actor?->canApproveLoans() ?? false);

        [$loan, $summaryCode] = DB::transaction(function () use (
            $rawItems,
            $borrowerName,
            $group,
            $memberId,
            $code,
            $loanType,
            $checkoutMode,
            $dueAt,
            $usageLocation,
            $purpose,
            $canAutoApprove,
            $actor
        ) {
            // Ekspansi jika ada entry bertipe 'kit' langsung dari API/test
            $expanded = [];
            foreach ($rawItems as $entry) {
                $entryType = (string) ($entry['type'] ?? '');

                if ($entryType === 'kit') {
                    $kit = Kit::with(['items.assetItem.asset', 'items.bulkStock.asset'])->findOrFail((int) $entry['id']);
                    if (! $kit->is_active || $kit->items->isEmpty()) {
                        throw ValidationException::withMessages([
                            'items' => "Kit {$kit->code} nonaktif atau belum memiliki isi.",
                        ]);
                    }
                    foreach ($kit->items as $ki) {
                        if ($ki->item_type === KitItem::TYPE_UNIT && $ki->asset_item_id) {
                            $expanded[] = [
                                'type' => LoanItem::TYPE_UNIT,
                                'id' => (int) $ki->asset_item_id,
                                'qty' => 1,
                                'source_kit_id' => $kit->id,
                            ];
                        } elseif ($ki->item_type === KitItem::TYPE_BULK && $ki->bulk_stock_id) {
                            $expanded[] = [
                                'type' => LoanItem::TYPE_BULK,
                                'id' => (int) $ki->bulk_stock_id,
                                'qty' => max(1, (int) $ki->quantity),
                                'source_kit_id' => $kit->id,
                            ];
                        }
                    }
                } else {
                    $expanded[] = [
                        'type' => $entryType === LoanItem::TYPE_BULK ? LoanItem::TYPE_BULK : LoanItem::TYPE_UNIT,
                        'id' => (int) ($entry['id'] ?? 0),
                        'qty' => max(1, (int) ($entry['qty'] ?? 1)),
                        'source_kit_id' => isset($entry['source_kit_id']) && $entry['source_kit_id'] !== '' ? (int) $entry['source_kit_id'] : null,
                    ];
                }
            }

            if ($expanded === []) {
                throw ValidationException::withMessages([
                    'items' => 'Tidak ada item valid di dalam keranjang.',
                ]);
            }

            $lockedUnits = [];
            $lockedBulks = [];
            $bulkDemand = [];
            $preparedRows = [];
            $needsApproval = $loanType === Loan::TYPE_LONG_TERM;

            $sourceKitIds = collect($expanded)->pluck('source_kit_id')->filter()->unique()->all();
            $kitMap = $sourceKitIds !== [] ? Kit::whereIn('id', $sourceKitIds)->get()->keyBy('id') : collect();
            foreach ($kitMap as $kit) {
                if ($kit->requires_approval) {
                    $needsApproval = true;
                }
            }

            foreach ($expanded as $row) {
                if ($row['type'] === LoanItem::TYPE_UNIT) {
                    $unitId = $row['id'];
                    if (isset($lockedUnits[$unitId])) {
                        continue; // hindari duplikat unit yang sama dalam 1 keranjang
                    }

                    /** @var AssetItem $unit */
                    $unit = AssetItem::with('asset')->lockForUpdate()->findOrFail($unitId);
                    $err = self::unitBorrowabilityError($unit);
                    if ($err !== null) {
                        throw ValidationException::withMessages([
                            'items' => "{$unit->nomor_seri_atau_qr} — {$err}",
                        ]);
                    }

                    if ((bool) ($unit->asset?->requires_approval ?? false)) {
                        $needsApproval = true;
                    }

                    $lockedUnits[$unitId] = $unit;
                    $preparedRows[] = [
                        'item_type' => LoanItem::TYPE_UNIT,
                        'asset_item_id' => $unit->id,
                        'bulk_stock_id' => null,
                        'source_kit_id' => $row['source_kit_id'],
                        'item_code_snapshot' => $unit->nomor_seri_atau_qr,
                        'item_name_snapshot' => $unit->asset?->nama_alat ?? 'Unit',
                        'qty_borrowed' => 1,
                    ];
                } else {
                    $bulkId = $row['id'];
                    $qty = max(1, (int) $row['qty']);

                    if (! isset($lockedBulks[$bulkId])) {
                        /** @var BulkStock $bulk */
                        $bulk = BulkStock::with('asset')->lockForUpdate()->findOrFail($bulkId);
                        $lockedBulks[$bulkId] = $bulk;
                    } else {
                        $bulk = $lockedBulks[$bulkId];
                    }

                    $bulkDemand[$bulkId] = ($bulkDemand[$bulkId] ?? 0) + $qty;

                    if ((bool) ($bulk->asset?->requires_approval ?? false)) {
                        $needsApproval = true;
                    }

                    $preparedRows[] = [
                        'item_type' => LoanItem::TYPE_BULK,
                        'asset_item_id' => null,
                        'bulk_stock_id' => $bulk->id,
                        'source_kit_id' => $row['source_kit_id'],
                        'item_code_snapshot' => $bulk->container_qr,
                        'item_name_snapshot' => $bulk->label ?: ($bulk->asset?->nama_alat ?? 'Wadah Massal'),
                        'qty_borrowed' => $qty,
                    ];
                }
            }

            // Validasi total permintaan setiap Wadah Massal terhadap stok tersedia
            foreach ($bulkDemand as $bulkId => $neededQty) {
                /** @var BulkStock $bulk */
                $bulk = $lockedBulks[$bulkId];
                if ((int) $bulk->available_qty < $neededQty) {
                    throw ValidationException::withMessages([
                        'items' => "Stok wadah {$bulk->label} tidak mencukupi (tersedia {$bulk->available_qty}, diminta {$neededQty}).",
                    ]);
                }
            }

            $shouldWaitApproval = $needsApproval && ! $canAutoApprove;
            $loanStatus = $shouldWaitApproval ? Loan::STATUS_PENDING_APPROVAL : Loan::STATUS_ACTIVE;
            $itemStatus = $shouldWaitApproval ? LoanItem::STATUS_PENDING_APPROVAL : LoanItem::STATUS_BORROWED;

            // Kompatibilitas v3: bila transaksi persis 1 unit satuan tanpa wadah massal, tautkan asset_item_id
            $singleUnitId = (count($preparedRows) === 1 && $preparedRows[0]['item_type'] === LoanItem::TYPE_UNIT)
                ? $preparedRows[0]['asset_item_id']
                : null;

            $loanCode = AssetCodeGenerator::nextLoanCode();

            $loan = Loan::create([
                'loan_code' => $loanCode,
                'asset_item_id' => $singleUnitId,
                'borrower_name' => $borrowerName,
                'group' => $group,
                'member_id' => $memberId,
                'code' => $code,
                'tanggal_pinjam' => now(),
                'due_at' => $dueAt,
                'usage_location' => $usageLocation !== '' ? $usageLocation : null,
                'purpose' => $purpose !== '' ? $purpose : null,
                'loan_type' => $loanType,
                'checkout_mode' => $checkoutMode,
                'status' => $loanStatus,
                'return_pin' => null,
                'requires_approval' => $needsApproval,
                'approved_by' => (! $shouldWaitApproval && $needsApproval) ? $actor?->id : null,
                'approved_at' => (! $shouldWaitApproval && $needsApproval) ? now() : null,
                'created_by' => $actor?->id,
            ]);

            foreach ($preparedRows as $itemData) {
                $loan->items()->create(array_merge($itemData, [
                    'qty_returned' => 0,
                    'status' => $itemStatus,
                ]));
            }

            if ($loanStatus === Loan::STATUS_ACTIVE) {
                foreach ($lockedUnits as $unit) {
                    $unit->update(['status' => AssetItem::STATUS_BORROWED]);
                }

                foreach ($bulkDemand as $bulkId => $neededQty) {
                    /** @var BulkStock $bulk */
                    $bulk = $lockedBulks[$bulkId];
                    $bulk->update([
                        'available_qty' => max(0, (int) $bulk->available_qty - $neededQty),
                        'borrowed_qty' => (int) $bulk->borrowed_qty + $neededQty,
                    ]);
                }
            }

            return [$loan->load('items'), $loanCode];
        });

        if ($loan->status === Loan::STATUS_ACTIVE) {
            broadcast(new LoanActivityEvent('borrow', $loan->id, $summaryCode, $borrowerName, $group))->toOthers();

            ActivityLogger::log(
                'loan.borrowed',
                "Peminjaman {$summaryCode} ({$loan->items->count()} item · {$loan->loanTypeLabel()}) oleh {$borrowerName} ({$group})",
                $loan,
                [
                    'loan_code' => $summaryCode,
                    'loan_type' => $loanType,
                    'checkout_mode' => $checkoutMode,
                    'items_count' => $loan->items->count(),
                    'borrower_name' => $borrowerName,
                    'group' => $group,
                    'member_id' => $memberId,
                    'auto_approved' => $loan->requires_approval && $loan->approved_by !== null,
                ],
                $actor,
            );
        } else {
            ActivityLogger::log(
                'loan.requested_approval',
                "Pengajuan ACC {$summaryCode} ({$loan->items->count()} item · {$loan->loanTypeLabel()}) oleh {$borrowerName} ({$group})",
                $loan,
                [
                    'loan_code' => $summaryCode,
                    'loan_type' => $loanType,
                    'checkout_mode' => $checkoutMode,
                    'items_count' => $loan->items->count(),
                    'borrower_name' => $borrowerName,
                    'group' => $group,
                    'member_id' => $memberId,
                ],
                $actor,
            );
        }

        return $loan;
    }

    /**
     * Persetujuan (ACC) peminjaman alat kritis / PJBL oleh KKK, Toolman, atau Super Admin.
     *
     * @throws ValidationException
     */
    public static function approveLoan(Loan $loan, User $approver): Loan
    {
        abort_unless($approver->is_active && $approver->canApproveLoans(), 403, 'Hanya KKK, Toolman, atau Super Admin yang dapat menyetujui peminjaman.');

        $approved = DB::transaction(function () use ($loan, $approver): Loan {
            /** @var Loan $lockedLoan */
            $lockedLoan = Loan::with('items')->lockForUpdate()->findOrFail($loan->id);

            if ($lockedLoan->status !== Loan::STATUS_PENDING_APPROVAL) {
                throw ValidationException::withMessages([
                    'status' => 'Peminjaman ini tidak berada dalam status Menunggu ACC.',
                ]);
            }

            $lockedUnits = [];
            $lockedBulks = [];
            $bulkDemand = [];

            foreach ($lockedLoan->items as $loanItem) {
                if ($loanItem->isUnit() && $loanItem->asset_item_id) {
                    $unit = AssetItem::lockForUpdate()->find($loanItem->asset_item_id);
                    if (! $unit) {
                        throw ValidationException::withMessages([
                            'items' => "Unit {$loanItem->item_code_snapshot} sudah dihapus dari inventaris.",
                        ]);
                    }
                    $err = self::unitBorrowabilityError($unit);
                    if ($err !== null) {
                        throw ValidationException::withMessages([
                            'items' => "Tidak bisa disetujui — {$unit->nomor_seri_atau_qr}: {$err}",
                        ]);
                    }
                    $lockedUnits[$unit->id] = $unit;
                } elseif ($loanItem->isBulk() && $loanItem->bulk_stock_id) {
                    $bulkId = $loanItem->bulk_stock_id;
                    if (! isset($lockedBulks[$bulkId])) {
                        $bulk = BulkStock::lockForUpdate()->find($bulkId);
                        if (! $bulk) {
                            throw ValidationException::withMessages([
                                'items' => "Wadah {$loanItem->item_name_snapshot} sudah dihapus.",
                            ]);
                        }
                        $lockedBulks[$bulkId] = $bulk;
                    }
                    $bulkDemand[$bulkId] = ($bulkDemand[$bulkId] ?? 0) + (int) $loanItem->qty_borrowed;
                }
            }

            foreach ($bulkDemand as $bulkId => $neededQty) {
                $bulk = $lockedBulks[$bulkId];
                if ((int) $bulk->available_qty < $neededQty) {
                    throw ValidationException::withMessages([
                        'items' => "Stok wadah {$bulk->label} tidak mencukupi (tersedia {$bulk->available_qty}, diminta {$neededQty}).",
                    ]);
                }
            }

            foreach ($lockedUnits as $unit) {
                $unit->update(['status' => AssetItem::STATUS_BORROWED]);
            }

            foreach ($bulkDemand as $bulkId => $neededQty) {
                $bulk = $lockedBulks[$bulkId];
                $bulk->update([
                    'available_qty' => max(0, (int) $bulk->available_qty - $neededQty),
                    'borrowed_qty' => (int) $bulk->borrowed_qty + $neededQty,
                ]);
            }

            $lockedLoan->items()->update(['status' => LoanItem::STATUS_BORROWED]);
            $lockedLoan->update([
                'status' => Loan::STATUS_ACTIVE,
                'tanggal_pinjam' => now(),
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'rejected_reason' => null,
            ]);

            return $lockedLoan->fresh('items');
        });

        broadcast(new LoanActivityEvent('borrow', $approved->id, $approved->displayCode(), $approved->borrower_name, $approved->group))->toOthers();

        ActivityLogger::log(
            'loan.approved',
            "Menyetujui (ACC) peminjaman {$approved->displayCode()} ({$approved->borrower_name}) oleh {$approver->name}",
            $approved,
            [
                'loan_code' => $approved->displayCode(),
                'approved_by' => $approver->name,
                'items_count' => $approved->items->count(),
            ],
            $approver,
        );

        return $approved;
    }

    /**
     * Penolakan pengajuan peminjaman alat kritis / PJBL oleh KKK, Toolman, atau Super Admin.
     *
     * @throws ValidationException
     */
    public static function rejectLoan(Loan $loan, User $approver, string $reason): Loan
    {
        abort_unless($approver->is_active && $approver->canApproveLoans(), 403, 'Hanya KKK, Toolman, atau Super Admin yang dapat menolak peminjaman.');

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'rejected_reason' => 'Alasan penolakan wajib diisi.',
            ]);
        }

        $rejected = DB::transaction(function () use ($loan, $approver, $reason): Loan {
            /** @var Loan $lockedLoan */
            $lockedLoan = Loan::lockForUpdate()->findOrFail($loan->id);

            if ($lockedLoan->status !== Loan::STATUS_PENDING_APPROVAL) {
                throw ValidationException::withMessages([
                    'status' => 'Peminjaman ini tidak berada dalam status Menunggu ACC.',
                ]);
            }

            $lockedLoan->items()->update(['status' => LoanItem::STATUS_CANCELLED]);
            $lockedLoan->update([
                'status' => Loan::STATUS_REJECTED,
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'rejected_reason' => $reason,
            ]);

            return $lockedLoan->fresh('items');
        });

        ActivityLogger::log(
            'loan.rejected',
            "Menolak pengajuan peminjaman {$rejected->displayCode()} ({$rejected->borrower_name}): {$reason}",
            $rejected,
            [
                'loan_code' => $rejected->displayCode(),
                'rejected_by' => $approver->name,
                'reason' => $reason,
            ],
            $approver,
        );

        return $rejected;
    }

    /**
     * Helper pinjam 1 unit (kompatibilitas penuh untuk pemanggil & test Fase 1/2).
     * PIN 6 digit sudah tidak wajib (nullable).
     *
     * @throws ValidationException
     */
    public static function borrow(int $itemId, string $borrowerName, string $group, ?string $pin = null, ?int $memberId = null, ?string $code = null): Loan
    {
        $pin = trim((string) $pin);
        if ($pin !== '' && ! preg_match('/^[0-9]{6}$/', $pin)) {
            throw ValidationException::withMessages([
                'return_pin' => __('loans.val_pin_format'),
            ]);
        }

        [$loan, $itemCode] = DB::transaction(function () use ($itemId, $borrowerName, $group, $pin, $memberId, $code) {
            /** @var AssetItem $item */
            $item = AssetItem::with('asset')->lockForUpdate()->findOrFail($itemId);

            if ($item->status === AssetItem::STATUS_INSTALLED) {
                throw ValidationException::withMessages([
                    'asset_item_id' => __('loans.val_installed'),
                ]);
            }

            if ($item->status === AssetItem::STATUS_RETIRED) {
                throw ValidationException::withMessages([
                    'asset_item_id' => __('loans.val_retired'),
                ]);
            }

            if ($item->status !== AssetItem::STATUS_AVAILABLE || $item->activeLoan()->exists()) {
                throw ValidationException::withMessages([
                    'asset_item_id' => __('loans.val_borrowed'),
                ]);
            }

            if ($item->kondisi !== 'baik') {
                throw ValidationException::withMessages([
                    'asset_item_id' => __('loans.val_damaged'),
                ]);
            }

            $loan = Loan::create([
                'loan_code' => AssetCodeGenerator::nextLoanCode(),
                'asset_item_id' => $item->id,
                'borrower_name' => $borrowerName,
                'group' => $group,
                'status' => Loan::STATUS_ACTIVE,
                'loan_type' => Loan::TYPE_DAILY,
                'checkout_mode' => auth()->user()?->isBorrower() ? 'mandiri' : 'petugas',
                'return_pin' => $pin !== '' ? $pin : null,
                'member_id' => $memberId,
                'code' => $code,
                'created_by' => auth()->id(),
            ]);

            $loan->items()->create([
                'item_type' => LoanItem::TYPE_UNIT,
                'asset_item_id' => $item->id,
                'item_code_snapshot' => $item->nomor_seri_atau_qr,
                'item_name_snapshot' => $item->asset?->nama_alat ?? 'Unit',
                'qty_borrowed' => 1,
                'qty_returned' => 0,
                'status' => LoanItem::STATUS_BORROWED,
            ]);

            $item->update(['status' => AssetItem::STATUS_BORROWED]);

            return [$loan, $item->nomor_seri_atau_qr];
        });

        broadcast(new LoanActivityEvent('borrow', $loan->id, $itemCode, $borrowerName, $group))->toOthers();

        ActivityLogger::log(
            'loan.borrowed',
            "Peminjaman {$itemCode} oleh {$borrowerName} ({$group})",
            $loan,
            [
                'item_code' => $itemCode,
                'borrower_name' => $borrowerName,
                'group' => $group,
                'member_id' => $memberId,
            ],
        );

        return $loan;
    }

    /**
     * Pengembalian penuh transaksi (mendukung pinjaman 1 unit, Kit 1x Scan, maupun keranjang campuran + Wadah Massal).
     * PIN 6 digit tidak lagi diminta di v4.
     *
     * Payload: qr, returned_by, return_relation (sendiri|wakil),
     * received_by (opsional, nama petugas), return_photo_path (opsional).
     *
     * @throws ValidationException
     */
    public static function returnLoan(Loan $loan, array $payload): void
    {
        $info = DB::transaction(function () use ($loan, $payload) {
            /** @var Loan $lockedLoan */
            $lockedLoan = Loan::with(['items.sourceKit', 'items.assetItem', 'items.bulkStock'])
                ->lockForUpdate()
                ->findOrFail($loan->id);

            if ($lockedLoan->status !== Loan::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'qr' => __('loans.val_closed'),
                ]);
            }

            $inputQr = mb_strtolower(trim((string) ($payload['qr'] ?? '')));
            $skipQrCheck = (bool) ($payload['skip_qr_check'] ?? false);

            if ($lockedLoan->items->isNotEmpty()) {
                $acceptedCodes = collect();
                if (filled($lockedLoan->loan_code)) {
                    $acceptedCodes->push(mb_strtolower((string) $lockedLoan->loan_code));
                }
                foreach ($lockedLoan->items as $li) {
                    $acceptedCodes->push(mb_strtolower((string) $li->item_code_snapshot));
                    if ($li->assetItem?->nomor_seri_atau_qr) {
                        $acceptedCodes->push(mb_strtolower($li->assetItem->nomor_seri_atau_qr));
                    }
                    if ($li->bulkStock?->container_qr) {
                        $acceptedCodes->push(mb_strtolower($li->bulkStock->container_qr));
                    }
                    if ($li->sourceKit?->code) {
                        $acceptedCodes->push(mb_strtolower($li->sourceKit->code));
                    }
                }
                $acceptedCodes = $acceptedCodes->filter()->unique()->values();

                if (! $skipQrCheck && ($inputQr === '' || ! $acceptedCodes->contains($inputQr))) {
                    throw ValidationException::withMessages([
                        'qr' => __('loans.val_qr_mismatch'),
                    ]);
                }

                $returnedBy = trim((string) ($payload['returned_by'] ?? ''));
                if ($returnedBy === '') {
                    throw ValidationException::withMessages([
                        'returned_by' => __('loans.val_returner_required'),
                    ]);
                }

                $relation = ($payload['return_relation'] ?? 'sendiri') === 'wakil' ? 'wakil' : 'sendiri';
                $receivedBy = trim((string) ($payload['received_by'] ?? ''));
                $now = now();

                foreach ($lockedLoan->items as $li) {
                    $remaining = $li->remainingQty();
                    if ($li->status === LoanItem::STATUS_RETURNED && $remaining === 0) {
                        continue;
                    }

                    if ($li->isUnit() && $li->asset_item_id) {
                        AssetItem::whereKey($li->asset_item_id)
                            ->where('status', AssetItem::STATUS_BORROWED)
                            ->update(['status' => AssetItem::STATUS_AVAILABLE]);
                    } elseif ($li->isBulk() && $li->bulk_stock_id && $remaining > 0) {
                        $bulk = BulkStock::lockForUpdate()->find($li->bulk_stock_id);
                        if ($bulk) {
                            $bulk->update([
                                'available_qty' => (int) $bulk->available_qty + $remaining,
                                'borrowed_qty' => max(0, (int) $bulk->borrowed_qty - $remaining),
                            ]);
                        }
                    }

                    $li->update([
                        'qty_returned' => $li->qty_borrowed,
                        'status' => LoanItem::STATUS_RETURNED,
                        'returned_at' => $now,
                    ]);
                }

                $lockedLoan->update([
                    'status' => Loan::STATUS_RETURNED,
                    'tanggal_kembali' => $now,
                    'returned_by' => $returnedBy,
                    'return_relation' => $relation,
                    'return_method' => $receivedBy !== '' ? 'petugas' : 'mandiri',
                    'received_by' => $receivedBy !== '' ? $receivedBy : null,
                    'return_photo_path' => $payload['return_photo_path'] ?? null,
                ]);

                $primaryCode = $lockedLoan->items->count() === 1
                    ? (string) $lockedLoan->items->first()->item_code_snapshot
                    : $lockedLoan->displayCode();

                return [
                    'loan_id' => $lockedLoan->id,
                    'item_code' => $primaryCode,
                    'borrower_name' => $lockedLoan->borrower_name,
                    'group' => $lockedLoan->group,
                    'by' => $returnedBy,
                ];
            }

            // Fallback pinjaman lama tanpa baris loan_items
            /** @var AssetItem|null $item */
            $item = $lockedLoan->asset_item_id
                ? AssetItem::lockForUpdate()->find($lockedLoan->asset_item_id)
                : null;

            if (! $item) {
                throw ValidationException::withMessages([
                    'qr' => __('loans.val_unit_deleted'),
                ]);
            }

            if (! $skipQrCheck && mb_strtolower(trim($item->nomor_seri_atau_qr)) !== $inputQr) {
                throw ValidationException::withMessages([
                    'qr' => __('loans.val_qr_mismatch'),
                ]);
            }

            $returnedBy = trim((string) ($payload['returned_by'] ?? ''));

            if ($returnedBy === '') {
                throw ValidationException::withMessages([
                    'returned_by' => __('loans.val_returner_required'),
                ]);
            }

            $relation = ($payload['return_relation'] ?? 'sendiri') === 'wakil' ? 'wakil' : 'sendiri';
            $receivedBy = trim((string) ($payload['received_by'] ?? ''));

            $lockedLoan->update([
                'status' => Loan::STATUS_RETURNED,
                'tanggal_kembali' => now(),
                'returned_by' => $returnedBy,
                'return_relation' => $relation,
                'return_method' => $receivedBy !== '' ? 'petugas' : 'mandiri',
                'received_by' => $receivedBy !== '' ? $receivedBy : null,
                'return_photo_path' => $payload['return_photo_path'] ?? null,
            ]);

            $item->update(['status' => AssetItem::STATUS_AVAILABLE]);

            return [
                'loan_id' => $lockedLoan->id,
                'item_code' => $item->nomor_seri_atau_qr,
                'borrower_name' => $lockedLoan->borrower_name,
                'group' => $lockedLoan->group,
                'by' => $returnedBy,
            ];
        });

        broadcast(new LoanActivityEvent(
            'return',
            $info['loan_id'],
            $info['item_code'],
            $info['borrower_name'],
            $info['group'],
            $info['by'],
        ))->toOthers();

        ActivityLogger::log(
            'loan.returned',
            "Pengembalian {$info['item_code']} oleh {$info['by']} (peminjam: {$info['borrower_name']})",
            $loan,
            [
                'item_code' => $info['item_code'],
                'returned_by' => $info['by'],
                'return_method' => trim((string) ($payload['received_by'] ?? '')) !== '' ? 'petugas' : 'mandiri',
                'received_by' => trim((string) ($payload['received_by'] ?? '')) ?: null,
                'has_photo' => filled($payload['return_photo_path'] ?? null),
            ],
        );
    }

    /**
     * Tutup paksa oleh superadmin: tanpa verifikasi QR.
     * Memulihkan seluruh unit satuan & stok wadah massal dalam transaksi keranjang.
     */
    public static function forceClose(Loan $loan, string $receivedBy, ?string $returnedBy = null): void
    {
        DB::transaction(function () use ($loan, $receivedBy, $returnedBy) {
            /** @var Loan $lockedLoan */
            $lockedLoan = Loan::with('items')->lockForUpdate()->findOrFail($loan->id);

            if ($lockedLoan->status !== Loan::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'qr' => __('loans.val_closed'),
                ]);
            }

            $now = now();

            foreach ($lockedLoan->items as $li) {
                $remaining = $li->remainingQty();
                if ($li->isUnit() && $li->asset_item_id) {
                    AssetItem::whereKey($li->asset_item_id)
                        ->where('status', AssetItem::STATUS_BORROWED)
                        ->update(['status' => AssetItem::STATUS_AVAILABLE]);
                } elseif ($li->isBulk() && $li->bulk_stock_id && $remaining > 0) {
                    $bulk = BulkStock::lockForUpdate()->find($li->bulk_stock_id);
                    if ($bulk) {
                        $bulk->update([
                            'available_qty' => (int) $bulk->available_qty + $remaining,
                            'borrowed_qty' => max(0, (int) $bulk->borrowed_qty - $remaining),
                        ]);
                    }
                }

                $li->update([
                    'qty_returned' => $li->qty_borrowed,
                    'status' => LoanItem::STATUS_RETURNED,
                    'returned_at' => $now,
                ]);
            }

            $lockedLoan->update([
                'status' => Loan::STATUS_RETURNED,
                'tanggal_kembali' => $now,
                'returned_by' => ($returnedBy !== null && trim($returnedBy) !== '') ? trim($returnedBy) : $lockedLoan->borrower_name,
                'return_relation' => 'sendiri',
                'return_method' => 'petugas',
                'received_by' => $receivedBy,
            ]);

            if ($lockedLoan->asset_item_id) {
                AssetItem::whereKey($lockedLoan->asset_item_id)
                    ->where('status', AssetItem::STATUS_BORROWED)
                    ->update(['status' => AssetItem::STATUS_AVAILABLE]);
            }
        });

        ActivityLogger::log(
            'loan.force_closed',
            "Tutup paksa pinjaman {$loan->displayCode()} ({$loan->borrower_name}) oleh {$receivedBy}",
            $loan,
            [
                'received_by' => $receivedBy,
                'returned_by' => $returnedBy ?: $loan->borrower_name,
            ],
        );
    }

    private static function unitBorrowabilityError(AssetItem $unit): ?string
    {
        if ($unit->status === AssetItem::STATUS_INSTALLED) {
            return __('loans.val_installed');
        }

        if ($unit->status === AssetItem::STATUS_RETIRED) {
            return __('loans.val_retired');
        }

        $hasActiveLoanItem = LoanItem::query()
            ->where('asset_item_id', $unit->id)
            ->where('status', LoanItem::STATUS_BORROWED)
            ->exists();

        if ($unit->status !== AssetItem::STATUS_AVAILABLE || $unit->activeLoan()->exists() || $hasActiveLoanItem) {
            return __('loans.val_borrowed');
        }

        if ($unit->kondisi !== 'baik') {
            return __('loans.val_damaged');
        }

        return null;
    }
}
