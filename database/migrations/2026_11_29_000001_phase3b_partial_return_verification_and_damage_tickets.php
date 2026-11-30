<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tambah kolom verifikasi akhir pada loans (non-destruktif)
        Schema::table('loans', function (Blueprint $table) {
            if (! Schema::hasColumn('loans', 'verified_by')) {
                $table->foreignId('verified_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('loans', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verified_by');
            }
        });

        // 2. Riwayat pengembalian (mendukung parsial bertahap & antrean verifikasi foto mandiri)
        if (! Schema::hasTable('loan_returns')) {
            Schema::create('loan_returns', function (Blueprint $table) {
                $table->id();
                $table->foreignId('loan_id')->constrained('loans')->cascadeOnDelete();
                $table->string('returned_by', 150);
                $table->string('return_relation', 16)->default('sendiri'); // sendiri | wakil
                $table->string('return_method', 16)->default('mandiri'); // mandiri | petugas
                $table->string('status', 30)->default('terverifikasi'); // menunggu_verifikasi | terverifikasi | ditolak
                $table->string('photo_path', 255)->nullable();
                $table->string('scanned_qr', 100)->nullable();
                $table->json('items_payload');
                $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->useCurrent();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->string('verification_note', 255)->nullable();
                $table->timestamps();

                $table->index(['loan_id', 'status']);
                $table->index(['status', 'submitted_at']);
            });
        }

        // 3. Tiket Kerusakan & Riwayat Servis per Unit / Wadah Massal
        if (! Schema::hasTable('damage_tickets')) {
            Schema::create('damage_tickets', function (Blueprint $table) {
                $table->id();
                $table->string('ticket_code', 32)->unique();
                $table->foreignId('asset_item_id')->nullable()->constrained('asset_items')->nullOnDelete();
                $table->foreignId('bulk_stock_id')->nullable()->constrained('bulk_stocks')->nullOnDelete();
                $table->foreignId('loan_id')->nullable()->constrained('loans')->nullOnDelete();
                $table->foreignId('loan_return_id')->nullable()->constrained('loan_returns')->nullOnDelete();
                $table->string('severity', 20)->default('ringan'); // ringan | sedang | berat
                $table->string('status', 30)->default('dilaporkan'); // dilaporkan | proses_servis | selesai | afkir
                $table->string('title', 180);
                $table->text('description')->nullable();
                $table->string('photo_path', 255)->nullable();
                $table->text('diagnosis')->nullable();
                $table->text('resolution_note')->nullable();
                $table->unsignedBigInteger('repair_cost')->nullable();
                $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reported_at')->useCurrent();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'reported_at']);
                $table->index(['asset_item_id', 'status']);
                $table->index('loan_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('damage_tickets');
        Schema::dropIfExists('loan_returns');

        Schema::table('loans', function (Blueprint $table) {
            if (Schema::hasColumn('loans', 'verified_by')) {
                $table->dropConstrainedForeignId('verified_by');
            }
            if (Schema::hasColumn('loans', 'verified_at')) {
                $table->dropColumn('verified_at');
            }
        });
    }
};
