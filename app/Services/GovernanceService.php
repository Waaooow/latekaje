<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

class GovernanceService
{
    public const KEY_DELEGATION_ENABLED = 'delegation_toolman_enabled';
    public const KEY_DELEGATION_UNTIL = 'delegation_toolman_until';
    public const KEY_PROCUREMENT_STRICT = 'procurement_strict_mode';
    public const KEY_MAINTENANCE_ENABLED = 'app_maintenance_enabled';
    public const KEY_MAINTENANCE_MESSAGE = 'app_maintenance_message';

    public static function isToolmanDelegationActive(): bool
    {
        if (! Setting::boolean(self::KEY_DELEGATION_ENABLED, false)) {
            return false;
        }

        $until = self::toolmanDelegationUntil();

        if ($until !== null && $until->isPast()) {
            Setting::set(self::KEY_DELEGATION_ENABLED, '0');
            Setting::set(self::KEY_DELEGATION_UNTIL, '');

            return false;
        }

        return true;
    }

    public static function toolmanDelegationUntil(): ?Carbon
    {
        $raw = trim((string) Setting::get(self::KEY_DELEGATION_UNTIL, ''));

        if ($raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function setToolmanDelegation(bool $enabled, ?int $durationHours = null, ?User $actor = null): void
    {
        Setting::set(self::KEY_DELEGATION_ENABLED, $enabled ? '1' : '0');

        $until = null;
        if ($enabled && $durationHours !== null && $durationHours > 0) {
            $until = now()->addHours($durationHours);
            Setting::set(self::KEY_DELEGATION_UNTIL, $until->toIso8601String());
        } else {
            Setting::set(self::KEY_DELEGATION_UNTIL, '');
        }

        ActivityLogger::log(
            $enabled ? 'governance.delegation_on' : 'governance.delegation_off',
            $enabled
                ? ('Menyalakan delegasi KKK → Toolman'.($until ? ' sampai '.$until->format('d M Y H:i') : ' (manual OFF)'))
                : 'Mematikan delegasi KKK → Toolman',
            null,
            ['enabled' => $enabled, 'until' => $until?->toIso8601String()],
            $actor,
        );
    }

    public static function canManageAssets(?User $user): bool
    {
        if (! $user || ! $user->is_active) {
            return false;
        }

        if ($user->isSuperadmin() || $user->isKkk()) {
            return true;
        }

        return $user->isToolman() && self::isToolmanDelegationActive();
    }

    public static function canManageProcurements(?User $user): bool
    {
        return self::canManageAssets($user);
    }

    public static function isProcurementStrictMode(): bool
    {
        return Setting::boolean(self::KEY_PROCUREMENT_STRICT, false);
    }

    public static function setProcurementStrictMode(bool $enabled, ?User $actor = null): void
    {
        Setting::set(self::KEY_PROCUREMENT_STRICT, $enabled ? '1' : '0');

        ActivityLogger::log(
            $enabled ? 'governance.procurement_strict_on' : 'governance.procurement_strict_off',
            $enabled
                ? 'Mengaktifkan Mode Ketat Barang Baru (wajib Sumber Anggaran, Tanggal, Foto & Harga)'
                : 'Mematikan Mode Ketat Barang Baru (mode input barang lama / opsional)',
            null,
            ['strict_mode' => $enabled],
            $actor,
        );
    }

    public static function isMaintenanceActive(): bool
    {
        try {
            return Setting::boolean(self::KEY_MAINTENANCE_ENABLED, false);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function maintenanceMessage(): string
    {
        try {
            $custom = trim((string) Setting::get(self::KEY_MAINTENANCE_MESSAGE, ''));
        } catch (\Throwable) {
            $custom = '';
        }

        return $custom !== ''
            ? $custom
            : 'Sistem LATEKAJE TJKT sedang dalam pemeliharaan berkala. Silakan kembali beberapa saat lagi.';
    }

    /**
     * Super Admin, KKK (admin), dan Toolman (staff) tetap dapat login & bekerja saat mode perawatan aktif.
     */
    public static function canBypassMaintenance(?User $user): bool
    {
        if (! $user || ! $user->is_active) {
            return false;
        }

        return $user->isSuperadmin() || $user->isKkk() || $user->isToolman();
    }

    public static function setMaintenanceMode(bool $enabled, ?string $message = null, ?User $actor = null): void
    {
        Setting::set(self::KEY_MAINTENANCE_ENABLED, $enabled ? '1' : '0');

        if ($message !== null) {
            Setting::set(self::KEY_MAINTENANCE_MESSAGE, trim($message));
        }

        // Bersihkan juga file maintenance bawaan Laravel bila sebelumnya pernah memakai `php artisan down`
        if (! $enabled && app()->isDownForMaintenance()) {
            try {
                Artisan::call('up');
            } catch (\Throwable) {
                // Abaikan jika file down tidak bisa dihapus dari konteks ini
            }
        }

        ActivityLogger::log(
            $enabled ? 'system.maintenance_on' : 'system.maintenance_off',
            $enabled
                ? 'Menyalakan mode perawatan pintar (akses dibuka untuk Super Admin, KKK, & Toolman)'
                : 'Mematikan mode perawatan aplikasi',
            null,
            ['enabled' => $enabled, 'message' => $message !== null ? trim($message) : null],
            $actor,
        );
    }
}
