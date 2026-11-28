<?php

namespace App\Filament\Resources\Kits\RelationManagers;

use App\Models\AssetItem;
use App\Models\BulkStock;
use App\Models\KitItem;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class KitItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Isi Kit (Unit Fisik & Kabel / Wadah Massal)';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['assetItem.asset', 'assetItem.location', 'bulkStock.asset']))
            ->defaultSort('id', 'asc')
            ->columns([
                TextColumn::make('item_type')
                    ->label('Tipe')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === KitItem::TYPE_BULK ? 'Wadah Massal' : 'Unit Satuan')
                    ->color(fn (string $state): string => $state === KitItem::TYPE_BULK ? 'info' : 'primary'),

                TextColumn::make('kode')
                    ->label('Kode QR')
                    ->badge()
                    ->color('gray')
                    ->state(fn (KitItem $record): string => $record->item_type === KitItem::TYPE_BULK
                        ? (string) ($record->bulkStock?->container_qr ?? '-')
                        : (string) ($record->assetItem?->nomor_seri_atau_qr ?? '-')),

                TextColumn::make('nama')
                    ->label('Nama Alat / Wadah')
                    ->state(fn (KitItem $record): string => $record->item_type === KitItem::TYPE_BULK
                        ? (string) ($record->bulkStock?->label ?: ($record->bulkStock?->asset?->nama_alat ?? '-'))
                        : (string) ($record->assetItem?->asset?->nama_alat ?? '-'))
                    ->description(fn (KitItem $record): ?string => $record->notes),

                TextColumn::make('quantity')
                    ->label('Qty')
                    ->badge()
                    ->color('info')
                    ->formatStateUsing(fn (int $state): string => "{$state}×"),

                TextColumn::make('status_ketersediaan')
                    ->label('Kondisi / Ketersediaan')
                    ->badge()
                    ->state(function (KitItem $record): string {
                        if ($record->item_type === KitItem::TYPE_BULK) {
                            $avail = (int) ($record->bulkStock?->available_qty ?? 0);

                            return $avail >= $record->quantity
                                ? "Tersedia ({$avail} di wadah)"
                                : "Stok Kurang ({$avail}/{$record->quantity})";
                        }

                        $unit = $record->assetItem;
                        if (! $unit) {
                            return 'Unit Dihapus';
                        }

                        if ($unit->kondisi !== 'baik') {
                            return 'Rusak ('.strtoupper($unit->kondisi).')';
                        }

                        return AssetItem::statusOptions()[$unit->status] ?? $unit->status;
                    })
                    ->color(function (KitItem $record): string {
                        if ($record->item_type === KitItem::TYPE_BULK) {
                            return ((int) ($record->bulkStock?->available_qty ?? 0)) >= $record->quantity ? 'success' : 'danger';
                        }

                        $unit = $record->assetItem;
                        if (! $unit || $unit->kondisi !== 'baik') {
                            return 'danger';
                        }

                        return $unit->status === AssetItem::STATUS_AVAILABLE ? 'success' : 'warning';
                    }),
            ])
            ->headerActions([
                Action::make('addUnit')
                    ->label('Tambah Unit Fisik')
                    ->icon('heroicon-o-plus-circle')
                    ->color('primary')
                    ->visible(fn (): bool => (bool) auth()->user()?->can('update', $this->getOwnerRecord()))
                    ->schema([
                        Select::make('asset_item_id')
                            ->label('Pilih Unit Fisik (Belum Masuk Kit Lain)')
                            ->searchable()
                            ->preload()
                            ->options(fn (): array => AssetItem::query()
                                ->with('asset')
                                ->whereNotIn('status', [AssetItem::STATUS_INSTALLED, AssetItem::STATUS_RETIRED])
                                ->whereDoesntHave('kitItem')
                                ->orderBy('nomor_seri_atau_qr')
                                ->limit(500)
                                ->get()
                                ->mapWithKeys(fn (AssetItem $u): array => [
                                    $u->id => "{$u->nomor_seri_atau_qr} — ".($u->asset?->nama_alat ?? 'Unit')." ({$u->status})",
                                ])
                                ->all())
                            ->required()
                            ->helperText('1 unit fisik hanya bisa berada di 1 kit. Unit terpasang/afkir tidak ditampilkan.'),

                        TextInput::make('notes')
                            ->label('Catatan (opsional)')
                            ->placeholder('cth: Unit utama dalam box')
                            ->maxLength(255),
                    ])
                    ->action(function (array $data): void {
                        $unitId = (int) $data['asset_item_id'];
                        if (KitItem::where('asset_item_id', $unitId)->exists()) {
                            Notification::make()
                                ->title('Unit sudah terdaftar di kit lain')
                                ->danger()
                                ->send();

                            return;
                        }

                        $this->getOwnerRecord()->items()->create([
                            'item_type' => KitItem::TYPE_UNIT,
                            'asset_item_id' => $unitId,
                            'quantity' => 1,
                            'notes' => blank($data['notes'] ?? null) ? null : trim((string) $data['notes']),
                        ]);

                        Notification::make()->title('Unit fisik ditambahkan ke Kit')->success()->send();
                    }),

                Action::make('addBulk')
                    ->label('Tambah Kabel / Wadah Massal')
                    ->icon('heroicon-o-cube')
                    ->color('info')
                    ->visible(fn (): bool => (bool) auth()->user()?->can('update', $this->getOwnerRecord()))
                    ->schema([
                        Select::make('bulk_stock_id')
                            ->label('Pilih Wadah Pinjam Massal')
                            ->searchable()
                            ->preload()
                            ->options(fn (): array => BulkStock::query()
                                ->with('asset')
                                ->orderBy('label')
                                ->get()
                                ->mapWithKeys(fn (BulkStock $b): array => [
                                    $b->id => "{$b->container_qr} — {$b->label} (tersedia: {$b->available_qty})",
                                ])
                                ->all())
                            ->required(),

                        TextInput::make('quantity')
                            ->label('Jumlah per 1× Pinjam Kit')
                            ->numeric()
                            ->default(1)
                            ->minValue(1)
                            ->maxValue(200)
                            ->required(),

                        TextInput::make('notes')
                            ->label('Catatan (opsional)')
                            ->placeholder('cth: Patchcord UTP 1m untuk praktik router')
                            ->maxLength(255),
                    ])
                    ->action(function (array $data): void {
                        $bulkId = (int) $data['bulk_stock_id'];
                        $qty = max(1, (int) $data['quantity']);

                        $existing = $this->getOwnerRecord()->items()
                            ->where('item_type', KitItem::TYPE_BULK)
                            ->where('bulk_stock_id', $bulkId)
                            ->first();

                        if ($existing) {
                            $existing->update([
                                'quantity' => $existing->quantity + $qty,
                                'notes' => blank($data['notes'] ?? null) ? $existing->notes : trim((string) $data['notes']),
                            ]);
                        } else {
                            $this->getOwnerRecord()->items()->create([
                                'item_type' => KitItem::TYPE_BULK,
                                'bulk_stock_id' => $bulkId,
                                'quantity' => $qty,
                                'notes' => blank($data['notes'] ?? null) ? null : trim((string) $data['notes']),
                            ]);
                        }

                        Notification::make()->title('Wadah massal ditambahkan ke Kit')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('editQty')
                    ->label('Ubah Qty')
                    ->icon('heroicon-o-pencil-square')
                    ->color('gray')
                    ->visible(fn (KitItem $record): bool => $record->item_type === KitItem::TYPE_BULK && (bool) auth()->user()?->can('update', $this->getOwnerRecord()))
                    ->schema([
                        TextInput::make('quantity')
                            ->label('Jumlah')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(200)
                            ->default(fn (KitItem $record): int => $record->quantity)
                            ->required(),
                    ])
                    ->action(function (KitItem $record, array $data): void {
                        $record->update(['quantity' => max(1, (int) $data['quantity'])]);
                        Notification::make()->title('Jumlah diperbarui')->success()->send();
                    }),

                DeleteAction::make()
                    ->label('Keluarkan')
                    ->modalHeading('Keluarkan Item dari Kit?')
                    ->modalDescription('Item tidak dihapus dari inventaris, hanya dikeluarkan dari paket Kit ini dan dicatat di Audit Log.')
                    ->visible(fn (): bool => (bool) auth()->user()?->can('update', $this->getOwnerRecord())),
            ]);
    }
}
