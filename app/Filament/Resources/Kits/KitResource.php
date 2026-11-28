<?php

namespace App\Filament\Resources\Kits;

use App\Filament\Resources\Kits\Pages\CreateKit;
use App\Filament\Resources\Kits\Pages\EditKit;
use App\Filament\Resources\Kits\Pages\ListKits;
use App\Filament\Resources\Kits\RelationManagers\KitItemsRelationManager;
use App\Models\AssetItem;
use App\Models\Kit;
use App\Models\Location;
use App\Services\AssetCodeGenerator;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class KitResource extends Resource
{
    protected static ?string $model = Kit::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static ?int $navigationSort = 14;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('common.nav_group_master');
    }

    public static function getNavigationLabel(): string
    {
        return 'Kit Custom (1× Scan)';
    }

    public static function getModelLabel(): string
    {
        return 'Kit Custom';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Kit Custom (1× Scan)';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label('Kode QR Kit (1× Scan)')
                ->default(fn (): string => AssetCodeGenerator::nextKitCode())
                ->required()
                ->unique(ignoreRecord: true)
                ->maxLength(64)
                ->suffixAction(
                    Action::make('generateKitCode')
                        ->icon('heroicon-o-arrow-path')
                        ->tooltip('Generate kode QR Kit baru')
                        ->action(fn (Set $set) => $set('code', AssetCodeGenerator::nextKitCode()))
                )
                ->helperText('Tempel stiker QR ini di luar kotak/box kit agar peminjaman cukup 1× scan.'),

            TextInput::make('name')
                ->label('Nama Kit / Paket Praktik')
                ->placeholder('cth: Kit Praktik FTTH 01 / Box MikroTik Dasar A')
                ->required()
                ->maxLength(150),

            Select::make('location_id')
                ->label(__('units.placement_label'))
                ->relationship('location', 'label')
                ->default(fn () => Location::where('key', 'gudang')->value('id'))
                ->searchable()
                ->preload()
                ->required(),

            TextInput::make('storage_spot')
                ->label('Titik Simpan / Almari / Rak')
                ->placeholder('cth: Almari 2 · Rak A')
                ->maxLength(120),

            Toggle::make('requires_approval')
                ->label('Wajib ACC KKK / Toolman')
                ->default(false)
                ->helperText('Jika mati, kit tetap otomatis meminta ACC bila di dalamnya ada unit bertanda alat kritis.'),

            Toggle::make('is_active')
                ->label('Kit Aktif (Siap Dipinjam)')
                ->default(true),

            Textarea::make('description')
                ->label('Deskripsi / Daftar Kelengkapan')
                ->rows(2)
                ->maxLength(500)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['location', 'items.assetItem.asset', 'items.bulkStock.asset']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')
                    ->label('QR Kit')
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->copyable(),

                TextColumn::make('name')
                    ->label('Nama Kit')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Kit $record): string => $record->summaryLabel()),

                TextColumn::make('location.label')
                    ->label(__('units.location_label'))
                    ->badge()
                    ->color('info')
                    ->description(fn (Kit $record): ?string => $record->storage_spot),

                IconColumn::make('critical')
                    ->label('Wajib ACC')
                    ->state(fn (Kit $record): bool => $record->needsApproval())
                    ->boolean()
                    ->trueIcon('heroicon-o-shield-exclamation')
                    ->falseIcon('heroicon-o-check-circle')
                    ->trueColor('warning')
                    ->falseColor('gray'),

                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),

                TextColumn::make('qr_printed_at')
                    ->label(__('units.print_status_label'))
                    ->badge()
                    ->state(fn (Kit $record): string => $record->isQrPrinted()
                        ? __('units.print_status_printed')
                        : __('units.print_status_unprinted'))
                    ->color(fn (Kit $record): string => $record->isQrPrinted() ? 'success' : 'warning')
                    ->description(fn (Kit $record): ?string => $record->isQrPrinted()
                        ? $record->qr_printed_at->format('d M Y H:i').' · '.max(1, (int) $record->qr_print_count).'×'
                        : null)
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('location_id')
                    ->label(__('units.location_label'))
                    ->relationship('location', 'label'),

                SelectFilter::make('qr_print_status')
                    ->label(__('units.print_status_label'))
                    ->options([
                        'unprinted' => __('units.print_status_unprinted'),
                        'printed' => __('units.print_status_printed'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'unprinted' => $query->whereNull('qr_printed_at'),
                            'printed' => $query->whereNotNull('qr_printed_at'),
                            default => $query,
                        };
                    }),
            ])
            ->headerActions([
                Action::make('printUnprintedKitQr')
                    ->label('Cetak QR Kit Belum Dicetak')
                    ->icon('heroicon-o-printer')
                    ->color('warning')
                    ->badge(fn (): ?string => ($c = Kit::whereNull('qr_printed_at')->count()) > 0 ? (string) $c : null)
                    ->visible(fn (): bool => Gate::allows('print', AssetItem::class))
                    ->url(fn (): string => route('print.qr', ['type' => 'kit', 'ids' => 'unprinted', 'preset' => 'medium_24']))
                    ->openUrlInNewTab(),

                Action::make('printAllKitQr')
                    ->label('Cetak Semua QR Kit')
                    ->icon('heroicon-o-qr-code')
                    ->color('gray')
                    ->visible(fn (): bool => Gate::allows('print', AssetItem::class))
                    ->url(fn (): string => route('print.qr', ['type' => 'kit', 'ids' => 'all', 'preset' => 'medium_24']))
                    ->openUrlInNewTab(),
            ])
            ->recordActions([
                Action::make('printQr')
                    ->label('Cetak QR')
                    ->icon('heroicon-o-qr-code')
                    ->color('gray')
                    ->visible(fn (): bool => Gate::allows('print', AssetItem::class))
                    ->url(fn (Kit $record): string => route('print.qr', ['type' => 'kit', 'ids' => $record->id, 'preset' => 'medium_24']))
                    ->openUrlInNewTab(),
                EditAction::make()->label('Kelola Isi & Edit'),
                DeleteAction::make()->label(__('common.delete')),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            KitItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKits::route('/'),
            'create' => CreateKit::route('/create'),
            'edit' => EditKit::route('/{record}/edit'),
        ];
    }
}
