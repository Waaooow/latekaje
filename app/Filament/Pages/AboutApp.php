<?php

namespace App\Filament\Pages;

use Composer\InstalledVersions;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class AboutApp extends Page
{
    public const APP_VERSION = '4.0.0';

    public const RELEASE_LABEL = 'LATEKAJE v4 — TJKT Production';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedInformationCircle;

    public static function getNavigationLabel(): string
    {
        return __('common.nav_about');
    }

    public function getTitle(): string|\Illuminate\Contracts\Support\Htmlable
    {
        return __('common.nav_about');
    }

    protected static ?int $navigationSort = 32;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('common.nav_group_system');
    }

    protected string $view = 'filament.pages.about-app';

    public function getShowTechnicalInfoProperty(): bool
    {
        $user = auth()->user();

        return $user !== null && in_array($user->role, ['superadmin', 'admin', 'staff'], true);
    }

    /**
     * @return array<string, string>
     */
    public function getTechnicalSpecsProperty(): array
    {
        $filamentVersion = '-';
        try {
            $filamentVersion = InstalledVersions::getPrettyVersion('filament/filament') ?? '-';
        } catch (\Throwable) {
            $filamentVersion = '5.x';
        }

        return [
            'Versi Aplikasi' => self::APP_VERSION.' ('.self::RELEASE_LABEL.')',
            'Framework' => 'Laravel '.app()->version().' · Filament '.$filamentVersion,
            'PHP Runtime' => PHP_VERSION,
            'Zona Waktu' => (string) config('app.timezone', 'Asia/Jakarta'),
            'Domain Email Default' => '@smkw9jepara.sch.id',
        ];
    }
}
