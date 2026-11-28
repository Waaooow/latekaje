<?php

namespace App\Filament\Resources\Loans\Tables;

use App\Filament\Exports\LoanExporter;
use App\Models\Loan;
use App\Services\LoanService;
use App\Services\SecureImageService;
use Filament\Actions\Action;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class LoansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'assetItem.asset',
                'member',
                'items.sourceKit',
                'approver',
            ]))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('loan_code')
                    ->label('Kode / Barang')
                    ->state(fn (Loan $record): string => $record->primaryCodeLabel())
                    ->description(fn (Loan $record): string => $record->itemsSummary())
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $w) use ($search): void {
                            $w->where('loan_code', 'like', "%{$search}%")
                                ->orWhereHas('assetItem', fn (Builder $q) => $q->where('nomor_seri_atau_qr', 'like', "%{$search}%"))
                                ->orWhereHas('items', fn (Builder $q) => $q
                                    ->where('item_code_snapshot', 'like', "%{$search}%")
                                    ->orWhere('item_name_snapshot', 'like', "%{$search}%"));
                        });
                    })
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('id', $direction)),

                TextColumn::make('borrower_name')
                    ->label(__('loans.col_borrower'))
                    ->description(fn (Loan $record): string => trim(
                        (string) $record->group
                        .($record->member ? ' · '.$record->member->memberTypeLabel() : '')
                        .($record->code ? ' · '.$record->code : '')
                    ))
                    ->searchable(['borrower_name', 'group', 'code'])
                    ->sortable(),

                TextColumn::make('loan_type')
                    ->label('Jenis')
                    ->badge()
                    ->state(fn (Loan $record): string => $record->loanTypeLabel())
                    ->color(fn (Loan $record): string => $record->isLongTerm() ? 'info' : 'gray')
                    ->description(function (Loan $record): ?string {
                        if (! $record->isLongTerm()) {
                            return $record->purpose ?: null;
                        }

                        $parts = [];
                        if ($record->due_at) {
                            $parts[] = 'Tempo: '.$record->due_at->format('d M Y H:i');
                        }
                        if ($record->usage_location) {
                            $parts[] = $record->usage_location;
                        }

                        return $parts !== [] ? implode(' · ', $parts) : null;
                    }),

                TextColumn::make('tanggal_pinjam')
                    ->label(__('loans.col_borrowed_at'))
                    ->dateTime('d M Y H:i')
                    ->sortable(),

                TextColumn::make('tanggal_kembali')
                    ->label(__('loans.col_returned_at'))
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('status')
                    ->label(__('loans.col_status'))
                    ->badge()
                    ->state(fn (Loan $record): string => $record->isOverdue()
                        ? 'Terlambat (PJBL)'
                        : $record->statusLabel())
                    ->color(fn (Loan $record): string => $record->statusColor())
                    ->description(function (Loan $record): ?string {
                        if ($record->status === Loan::STATUS_REJECTED && filled($record->rejected_reason)) {
                            return 'Alasan: '.$record->rejected_reason;
                        }
                        if ($record->approved_at && $record->approver) {
                            return 'ACC: '.$record->approver->name;
                        }

                        return null;
                    }),

                TextColumn::make('returned_by')
                    ->label(__('loans.col_returned_by'))
                    ->description(fn (Loan $record) => trim(
                        ($record->return_relation === 'wakil' ? __('loans.relation_proxy') : __('loans.relation_self'))
                        .($record->received_by ? __('loans.received_by_suffix', ['name' => $record->received_by]) : '')
                    ))
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('return_method')
                    ->label(__('loans.col_method'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === 'petugas' ? __('loans.method_staff') : ($state ? __('loans.method_self') : '-'))
                    ->color(fn (?string $state): string => $state === 'petugas' ? 'info' : 'gray')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('loans.filter_status'))
                    ->options([
                        'aktif_dan_acc' => 'Dipinjam & Menunggu ACC',
                        Loan::STATUS_PENDING_APPROVAL => 'Menunggu ACC (Kritis / PJBL)',
                        Loan::STATUS_ACTIVE => __('loans.filter_borrowed'),
                        Loan::STATUS_RETURNED => __('loans.filter_returned'),
                        Loan::STATUS_REJECTED => 'Ditolak',
                        'semua' => __('loans.filter_all'),
                    ])
                    ->default('aktif_dan_acc')
                    ->placeholder(__('loans.filter_all'))
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (blank($value) || $value === 'semua') {
                            return $query;
                        }

                        if ($value === 'aktif_dan_acc') {
                            return $query->whereIn('status', [Loan::STATUS_PENDING_APPROVAL, Loan::STATUS_ACTIVE]);
                        }

                        return $query->where('status', $value);
                    }),

                SelectFilter::make('loan_type')
                    ->label('Jenis Peminjaman')
                    ->options(Loan::loanTypeOptions()),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(LoanExporter::class)
                    ->visible(fn (): bool => in_array(auth()->user()?->role, ['superadmin', 'admin', 'staff', 'assistant'], true))
                    ->formats([ExportFormat::Xlsx, ExportFormat::Csv])
                    ->label(__('loans.export_recap'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success'),
            ])
            ->recordActions([
                Action::make('detailItems')
                    ->label('Detail')
                    ->icon('heroicon-o-list-bullet')
                    ->color('gray')
                    ->modalHeading(fn (Loan $record): string => 'Rincian Peminjaman '.$record->displayCode())
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(function (Loan $record): HtmlString {
                        $record->loadMissing(['items.sourceKit', 'approver']);
                        $rows = '';
                        foreach ($record->items as $li) {
                            $typeBadge = $li->isBulk() ? 'Wadah Massal' : 'Unit Satuan';
                            $kitInfo = $li->sourceKit ? ' · Kit: '.e($li->sourceKit->code) : '';
                            $qtyInfo = $li->isBulk() ? "{$li->qty_borrowed} pcs (kembali {$li->qty_returned})" : '1 unit';
                            $rows .= '<tr>'
                                .'<td style="padding:6px 8px;border-bottom:1px solid #e5e7eb;font-family:monospace;font-weight:700;">'.e($li->item_code_snapshot).'</td>'
                                .'<td style="padding:6px 8px;border-bottom:1px solid #e5e7eb;">'.e($li->item_name_snapshot).'<div style="font-size:11px;color:#6b7280;">'.$typeBadge.$kitInfo.'</div></td>'
                                .'<td style="padding:6px 8px;border-bottom:1px solid #e5e7eb;">'.e($qtyInfo).'</td>'
                                .'<td style="padding:6px 8px;border-bottom:1px solid #e5e7eb;">'.e($li->status).'</td>'
                                .'</tr>';
                        }

                        if ($rows === '') {
                            $rows = '<tr><td colspan="4" style="padding:8px;color:#6b7280;">'.e($record->nama_alat).'</td></tr>';
                        }

                        $meta = '<div style="margin-bottom:10px;font-size:13px;line-height:1.55;">'
                            .'<div><strong>Peminjam:</strong> '.e($record->borrower_name).' ('.e($record->group).')</div>'
                            .'<div><strong>Jenis:</strong> '.e($record->loanTypeLabel()).' · <strong>Status:</strong> '.e($record->statusLabel()).'</div>'
                            .($record->due_at ? '<div><strong>Estimasi Kembali:</strong> '.e($record->due_at->format('d M Y H:i')).'</div>' : '')
                            .($record->usage_location ? '<div><strong>Lokasi Pemakaian:</strong> '.e($record->usage_location).'</div>' : '')
                            .($record->purpose ? '<div><strong>Keperluan:</strong> '.e($record->purpose).'</div>' : '')
                            .($record->approver ? '<div><strong>Diproses ACC Oleh:</strong> '.e($record->approver->name).'</div>' : '')
                            .($record->rejected_reason ? '<div style="color:#dc2626;"><strong>Alasan Penolakan:</strong> '.e($record->rejected_reason).'</div>' : '')
                            .'</div>';

                        return new HtmlString(
                            $meta
                            .'<div style="overflow-x:auto;"><table style="width:100%;border-collapse:collapse;font-size:13px;">'
                            .'<thead><tr style="text-align:left;border-bottom:2px solid #cbd5e1;">'
                            .'<th style="padding:6px 8px;">Kode QR</th>'
                            .'<th style="padding:6px 8px;">Nama Barang</th>'
                            .'<th style="padding:6px 8px;">Jumlah</th>'
                            .'<th style="padding:6px 8px;">Status</th>'
                            .'</tr></thead><tbody>'.$rows.'</tbody></table></div>'
                        );
                    }),

                Action::make('approveLoan')
                    ->label('Setujui (ACC)')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (Loan $record): bool => $record->isPendingApproval() && (bool) auth()->user()?->can('approve', $record))
                    ->requiresConfirmation()
                    ->modalHeading('Setujui (ACC) Peminjaman?')
                    ->modalDescription(fn (Loan $record): string => "Menyetujui peminjaman {$record->displayCode()} untuk {$record->borrower_name} ({$record->group}) — {$record->itemsSummary()}. Unit & stok wadah akan langsung dikunci sebagai Dipinjam.")
                    ->action(function (Loan $record): void {
                        $user = auth()->user();
                        abort_unless($user !== null && $user->canApproveLoans(), 403);

                        try {
                            LoanService::approveLoan($record, $user);
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->title('Gagal menyetujui peminjaman')
                                ->body(collect($e->errors())->flatten()->implode(' '))
                                ->danger()
                                ->persistent()
                                ->send();

                            throw $e;
                        }

                        Notification::make()
                            ->title("Peminjaman {$record->displayCode()} disetujui (ACC)")
                            ->success()
                            ->send();
                    }),

                Action::make('rejectLoan')
                    ->label('Tolak')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Loan $record): bool => $record->isPendingApproval() && (bool) auth()->user()?->can('approve', $record))
                    ->modalHeading('Tolak Pengajuan Peminjaman')
                    ->schema([
                        Textarea::make('rejected_reason')
                            ->label('Alasan Penolakan')
                            ->placeholder('cth: Alat sedang dijadwalkan untuk ujian praktik besok')
                            ->required()
                            ->maxLength(255)
                            ->rows(2),
                    ])
                    ->action(function (Loan $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user !== null && $user->canApproveLoans(), 403);

                        LoanService::rejectLoan($record, $user, (string) ($data['rejected_reason'] ?? ''));

                        Notification::make()
                            ->title("Pengajuan {$record->displayCode()} ditolak")
                            ->warning()
                            ->send();
                    }),

                Action::make('lihatFoto')
                    ->label(__('loans.action_view_photo'))
                    ->icon('heroicon-o-photo')
                    ->color('gray')
                    ->visible(fn (Loan $record): bool => filled($record->return_photo_path) && (bool) auth()->user()?->can('view', $record))
                    ->url(fn (Loan $record): string => route('files.loans.return-photo', $record))
                    ->openUrlInNewTab(),

                Action::make('forceClose')
                    ->label(__('loans.action_force_close'))
                    ->icon('heroicon-o-bolt')
                    ->color('danger')
                    ->visible(fn (Loan $record): bool => $record->isActive() && (bool) auth()->user()?->isSuperadmin())
                    ->requiresConfirmation()
                    ->modalHeading(__('loans.force_close_heading'))
                    ->modalDescription(__('loans.force_close_desc'))
                    ->schema([
                        TextInput::make('received_by')
                            ->label(__('loans.form_received_by_label'))
                            ->required()
                            ->default(fn () => auth()->user()?->name),

                        TextInput::make('returned_by')
                            ->label(__('loans.form_returned_by_label'))
                            ->placeholder(__('loans.form_returned_by_placeholder')),
                    ])
                    ->action(function (Loan $record, array $data): void {
                        abort_unless((bool) auth()->user()?->isSuperadmin(), 403);

                        LoanService::forceClose(
                            $record,
                            (string) ($data['received_by'] ?? ''),
                            isset($data['returned_by']) && $data['returned_by'] !== '' ? (string) $data['returned_by'] : null,
                        );

                        Notification::make()
                            ->title(__('loans.force_closed_title'))
                            ->success()
                            ->send();
                    }),

                Action::make('kembalikan')
                    ->label(__('loans.action_return'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Loan $record): bool => $record->isActive() && (bool) auth()->user()?->can('view', $record))
                    ->modalHeading(fn (Loan $record): string => __('loans.return_modal_heading').' — '.$record->displayCode())
                    ->modalDescription(function (Loan $record): HtmlString {
                        $itemNote = $record->items->count() > 1
                            ? '<p class="lk-hint" style="margin-bottom:0.5rem;"><strong>Transaksi '.$record->items->count().' item:</strong> scan salah satu QR Unit / QR Kit / QR Wadah untuk memverifikasi pengembalian seluruh isi transaksi.</p>'
                            : '';

                        return new HtmlString($itemNote.'
                            <div x-data="latekajeScanner(\'reader-table-return\', \'qr-table-return-field\')" x-init="init()" style="margin-bottom: 0.75rem;">
                                <div id="reader-table-return" class="lk-reader"></div>
                                <p class="lk-status" x-text="status"></p>
                                <p class="lk-error" x-show="error" x-text="error"></p>
                                <div class="lk-row" x-show="cameras.length > 1" style="grid-template-columns: 1fr;">
                                    <select x-model="cameraId" @change="restart()" class="lk-select">
                                        <template x-for="c in cameras" :key="c.id"><option :value="c.id" x-text="c.label || c.id"></option></template>
                                    </select>
                                </div>
                                <div class="lk-row">
                                    <button type="button" @click="restart()" class="lk-btn lk-btn-primary">'.__('loans.scan_retry').'</button>
                                    <button type="button" @click="stop()" class="lk-btn">'.__('loans.camera_off').'</button>
                                </div>
                                <p class="lk-hint">'.__('loans.scan_hint_table').'</p>
                            </div>
                        ');
                    })
                    ->schema([
                        TextInput::make('nomor_seri_atau_qr')
                            ->label(__('loans.form_qr_label'))
                            ->placeholder('Scan / ketik QR Unit, Kit, Wadah, atau Kode Transaksi')
                            ->required()
                            ->live()
                            ->extraAttributes(['id' => 'qr-table-return-field']),

                        TextInput::make('returned_by')
                            ->label(__('loans.form_returned_by_label'))
                            ->required()
                            ->placeholder(__('loans.form_returned_by_placeholder'))
                            ->default(function () {
                                $user = auth()->user();

                                if ($user && ($user->member_id || $user->code)) {
                                    return $user->member?->name ?? $user->name;
                                }

                                return null;
                            }),

                        Select::make('return_relation')
                            ->label(__('loans.form_relation_label'))
                            ->options([
                                'sendiri' => __('loans.form_relation_self'),
                                'wakil' => __('loans.form_relation_proxy'),
                            ])
                            ->default('sendiri')
                            ->required(),

                        TextInput::make('received_by')
                            ->label(__('loans.form_received_by_label'))
                            ->placeholder(__('loans.form_received_by_placeholder'))
                            ->default(fn () => ! auth()->user()?->isBorrower() ? auth()->user()?->name : null)
                            ->visible(fn (): bool => ! auth()->user()?->isBorrower()),

                        FileUpload::make('return_photo_path')
                            ->label(__('loans.form_photo_label'))
                            ->image()
                            ->disk('local')
                            ->directory('returns/raw')
                            ->visibility('private')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(4096),
                    ])
                    ->action(function (Loan $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user !== null && (! $user->isBorrower() || $user->ownsLoan($record)), 403);

                        // Anti-spoofing: peminjam tidak boleh mengisi received_by (metode petugas).
                        $receivedBy = $user->isBorrower() ? '' : (string) ($data['received_by'] ?? '');

                        $photoPath = $data['return_photo_path'] ?? null;

                        try {
                            if (filled($photoPath) && is_string($photoPath)) {
                                $photoPath = SecureImageService::sanitizeStoredImage($photoPath, 'local', 'returns');
                            }

                            LoanService::returnLoan($record, [
                                'qr' => (string) ($data['nomor_seri_atau_qr'] ?? ''),
                                'returned_by' => (string) ($data['returned_by'] ?? ''),
                                'return_relation' => (string) ($data['return_relation'] ?? 'sendiri'),
                                'received_by' => $receivedBy,
                                'return_photo_path' => $photoPath,
                            ]);
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->title(__('loans.return_failed_title'))
                                ->body(collect($e->errors())->flatten()->implode(' '))
                                ->danger()
                                ->persistent()
                                ->send();

                            throw $e;
                        }

                        Notification::make()
                            ->title(__('loans.returned_title'))
                            ->body(__('loans.returned_body', ['name' => $record->borrower_name]))
                            ->success()
                            ->send();
                    }),
            ]);
    }
}
