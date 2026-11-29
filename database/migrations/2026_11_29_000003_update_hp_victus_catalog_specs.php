<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assets')) {
            return;
        }

        $now = now();

        DB::table('assets')
            ->where(function ($query): void {
                $query->where('kode_aset', 'TJKT-PC-005')
                    ->orWhere('nama_alat', 'Laptop HP Victus 15 (Core i5-13420H)');
            })
            ->update([
                'nama_alat' => 'Laptop HP Victus 15 (15-fa2666TX)',
                'spesifikasi' => 'Intel Core i5-13420H (8C/12T s/d 4.6GHz), layar 15.6" FHD IPS 144Hz, RAM 16GB DDR4-3200, SSD 512GB PCIe Gen4 NVMe, NVIDIA GeForce RTX 3050 6GB GDDR6, Wi-Fi 6/6E, RJ45, HDMI 2.1, USB-C, baterai 52.5Wh, adaptor 120W',
                'updated_at' => $now,
            ]);

        DB::table('assets')
            ->where(function ($query): void {
                $query->where('kode_aset', 'TJKT-PC-006')
                    ->orWhere('nama_alat', 'Charger Laptop HP Victus');
            })
            ->update([
                'nama_alat' => 'Charger Laptop HP Victus 120W',
                'spesifikasi' => 'Adaptor daya asli HP Smart AC Power Adapter 120W (19.5V 6.15A, konektor smart pin) untuk Laptop HP Victus 15 (15-fa2666TX)',
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('assets')) {
            return;
        }

        $now = now();

        DB::table('assets')
            ->where('kode_aset', 'TJKT-PC-005')
            ->update([
                'nama_alat' => 'Laptop HP Victus 15 (Core i5-13420H)',
                'spesifikasi' => 'Intel Core i5-13420H (8C/12T s/d 4.6GHz), layar 15.6" FHD IPS 144Hz, RAM DDR4-3200, SSD 512GB PCIe Gen4 NVMe, NVIDIA RTX 3050/4050 6GB, Wi-Fi 6, RJ45, HDMI 2.1, USB-C',
                'updated_at' => $now,
            ]);

        DB::table('assets')
            ->where('kode_aset', 'TJKT-PC-006')
            ->update([
                'nama_alat' => 'Charger Laptop HP Victus',
                'spesifikasi' => 'Adaptor daya asli HP Smart AC Power Adapter 150W/200W untuk Laptop HP Victus 15',
                'updated_at' => $now,
            ]);
    }
};
