<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Master Kit Custom (1x Scan)
        if (! Schema::hasTable('kits')) {
            Schema::create('kits', function (Blueprint $table) {
                $table->id();
                $table->string('code', 64)->unique();
                $table->string('name', 150);
                $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
                $table->string('storage_spot', 120)->nullable();
                $table->text('description')->nullable();
                $table->boolean('requires_approval')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamp('qr_printed_at')->nullable();
                $table->unsignedInteger('qr_print_count')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // 2. Anggota / Isi Kit (Unit Fisik & Wadah Massal)
        if (! Schema::hasTable('kit_items')) {
            Schema::create('kit_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kit_id')->constrained('kits')->cascadeOnDelete();
                $table->string('item_type', 20)->default('unit'); // unit | bulk
                $table->foreignId('asset_item_id')->nullable()->unique()->constrained('asset_items')->nullOnDelete();
                $table->foreignId('bulk_stock_id')->nullable()->constrained('bulk_stocks')->nullOnDelete();
                $table->unsignedInteger('quantity')->default(1);
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['kit_id', 'item_type']);
                $table->index(['kit_id', 'bulk_stock_id']);
            });
        }

        // 3. Upgrade tabel loans secara non-destruktif untuk Checkout Keranjang, PJBL, & ACC Selektif
        $this->widenLoansStatusColumn();

        Schema::table('loans', function (Blueprint $table) {
            if (! Schema::hasColumn('loans', 'loan_code')) {
                $table->string('loan_code', 32)->nullable()->unique()->after('id');
            }
            if (! Schema::hasColumn('loans', 'loan_type')) {
                $table->string('loan_type', 20)->default('daily')->after('status'); // daily | long_term
            }
            if (! Schema::hasColumn('loans', 'checkout_mode')) {
                $table->string('checkout_mode', 20)->default('petugas')->after('loan_type'); // mandiri | petugas
            }
            if (! Schema::hasColumn('loans', 'due_at')) {
                $table->timestamp('due_at')->nullable()->after('tanggal_pinjam');
            }
            if (! Schema::hasColumn('loans', 'usage_location')) {
                $table->string('usage_location', 150)->nullable()->after('due_at');
            }
            if (! Schema::hasColumn('loans', 'purpose')) {
                $table->string('purpose', 255)->nullable()->after('usage_location');
            }
            if (! Schema::hasColumn('loans', 'requires_approval')) {
                $table->boolean('requires_approval')->default(false)->after('purpose');
            }
            if (! Schema::hasColumn('loans', 'approved_by')) {
                $table->foreignId('approved_by')->nullable()->after('requires_approval')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('loans', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            }
            if (! Schema::hasColumn('loans', 'rejected_reason')) {
                $table->string('rejected_reason', 255)->nullable()->after('approved_at');
            }
            if (! Schema::hasColumn('loans', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('rejected_reason')->constrained('users')->nullOnDelete();
            }
        });

        // 4. Rincian item dalam 1 transaksi peminjaman (mendukung campuran Unit + Kit + Wadah Massal + siap parsial Fase 3B)
        if (! Schema::hasTable('loan_items')) {
            Schema::create('loan_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('loan_id')->constrained('loans')->cascadeOnDelete();
                $table->string('item_type', 20)->default('unit'); // unit | bulk
                $table->foreignId('asset_item_id')->nullable()->constrained('asset_items')->nullOnDelete();
                $table->foreignId('bulk_stock_id')->nullable()->constrained('bulk_stocks')->nullOnDelete();
                $table->foreignId('source_kit_id')->nullable()->constrained('kits')->nullOnDelete();
                $table->string('item_code_snapshot', 64);
                $table->string('item_name_snapshot', 255);
                $table->unsignedInteger('qty_borrowed')->default(1);
                $table->unsignedInteger('qty_returned')->default(0);
                $table->string('status', 30)->default('dipinjam'); // menunggu_acc | dipinjam | kembali | dibatalkan
                $table->timestamp('returned_at')->nullable();
                $table->string('return_condition', 30)->nullable(); // baik | rusak | hilang
                $table->string('return_notes', 255)->nullable();
                $table->timestamps();

                $table->index(['loan_id', 'status']);
                $table->index(['asset_item_id', 'status']);
                $table->index(['bulk_stock_id', 'status']);
                $table->index('source_kit_id');
            });
        }

        // 5. Backfill idempoten: salin pinjaman lama (v3) yang belum punya loan_items agar konsisten di tampilan v4
        $legacyLoans = DB::table('loans')
            ->whereNotNull('asset_item_id')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('loan_items')
                    ->whereColumn('loan_items.loan_id', 'loans.id');
            })
            ->get(['id', 'asset_item_id', 'status', 'tanggal_pinjam', 'tanggal_kembali', 'created_at', 'updated_at']);

        if ($legacyLoans->isNotEmpty()) {
            $itemIds = $legacyLoans->pluck('asset_item_id')->unique()->all();
            $unitMap = DB::table('asset_items')
                ->leftJoin('assets', 'assets.id', '=', 'asset_items.asset_id')
                ->whereIn('asset_items.id', $itemIds)
                ->get(['asset_items.id', 'asset_items.nomor_seri_atau_qr', 'assets.nama_alat'])
                ->keyBy('id');

            foreach ($legacyLoans as $row) {
                $unit = $unitMap->get($row->asset_item_id);
                $isReturned = $row->status === 'kembali';

                DB::table('loan_items')->insert([
                    'loan_id' => $row->id,
                    'item_type' => 'unit',
                    'asset_item_id' => $row->asset_item_id,
                    'bulk_stock_id' => null,
                    'source_kit_id' => null,
                    'item_code_snapshot' => (string) ($unit->nomor_seri_atau_qr ?? 'UNIT-#'.$row->asset_item_id),
                    'item_name_snapshot' => (string) ($unit->nama_alat ?? 'Alat Inventaris'),
                    'qty_borrowed' => 1,
                    'qty_returned' => $isReturned ? 1 : 0,
                    'status' => $isReturned ? 'kembali' : 'dipinjam',
                    'returned_at' => $isReturned ? $row->tanggal_kembali : null,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ]);
            }
        }
    }

    private function widenLoansStatusColumn(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $prefix = (string) config('database.connections.mysql.prefix', '');
        $table = $prefix.'loans';

        $statusCol = DB::selectOne("SHOW COLUMNS FROM `{$table}` LIKE 'status'");
        if ($statusCol && str_starts_with(strtolower((string) $statusCol->Type), 'varchar')) {
            return;
        }

        $keyNames = collect(DB::select("SHOW INDEX FROM `{$table}`"))->pluck('Key_name')->all();
        $cols = collect(DB::select("SHOW COLUMNS FROM `{$table}`"))->pluck('Field')->all();

        // Lepas sementara generated column active_item_id sebelum mengubah ENUM status -> VARCHAR(30)
        if (in_array('v3_loans_active_item_id_unique', $keyNames, true)) {
            DB::statement("ALTER TABLE `{$table}` DROP INDEX `v3_loans_active_item_id_unique`");
        }
        if (in_array('active_item_id', $cols, true)) {
            DB::statement("ALTER TABLE `{$table}` DROP COLUMN `active_item_id`");
        }

        DB::statement("ALTER TABLE `{$table}` MODIFY COLUMN `status` VARCHAR(30) NOT NULL DEFAULT 'aktif'");

        DB::statement(
            "ALTER TABLE `{$table}` ADD COLUMN `active_item_id` BIGINT UNSIGNED
             GENERATED ALWAYS AS (IF(`status` = 'aktif', `asset_item_id`, NULL)) VIRTUAL"
        );
        DB::statement("ALTER TABLE `{$table}` ADD UNIQUE KEY `v3_loans_active_item_id_unique` (`active_item_id`)");
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_items');
        Schema::dropIfExists('kit_items');
        Schema::dropIfExists('kits');

        Schema::table('loans', function (Blueprint $table) {
            foreach (['approved_by', 'created_by'] as $fkCol) {
                if (Schema::hasColumn('loans', $fkCol)) {
                    $table->dropConstrainedForeignId($fkCol);
                }
            }

            $dropCols = array_values(array_filter([
                'loan_code',
                'loan_type',
                'checkout_mode',
                'due_at',
                'usage_location',
                'purpose',
                'requires_approval',
                'approved_at',
                'rejected_reason',
            ], fn (string $c): bool => Schema::hasColumn('loans', $c)));

            if ($dropCols !== []) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
