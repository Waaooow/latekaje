<?php

namespace App\Filament\Widgets;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetItem;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class BorrowerCatalogAvailabilityWidget extends BaseWidget
{
    protected static ?int $sort = 3;

    protected static ?bool $isLazyLoaded = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->is_active && $user->isBorrower();
    }

    protected function getTableHeading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return 'Cek Ketersediaan Alat TJKT';
    }

    public function table(Table $table): Table
    {
        return $table
            ->description('Cari cepat ketersediaan perangkat praktik siap pinjam di Gudang TJKT (tidak menampilkan unit terpasang tetap maupun informasi anggaran).')
            ->query($this->getAvailabilityQuery())
            ->columns([
                TextColumn::make('nama_alat')
                    ->label('Nama Alat')
                    ->searchable(['nama_alat', 'spesifikasi', 'kode_aset'])
                    ->description(fn (Asset $record): ?string => filled($record->spesifikasi)
                        ? Str::limit((string) $record->spesifikasi, 70)
                        : null)
                    ->wrap(),

                TextColumn::make('category.name')
                    ->label('Kategori')
                    ->badge()
                    ->color('gray')
                    ->placeholder('Umum'),

                TextColumn::make('availability_status')
                    ->label('Ketersediaan')
                    ->badge()
                    ->state(function (Asset $record): string {
                        if ($record->isBulkReturnable()) {
                            $avail = (int) ($record->bulk_available_sum ?? 0);
                            $total = (int) ($record->bulk_total_sum ?? 0);

                            return $avail > 0
                                ? "Tersedia {$avail} / {$total} pcs"
                                : "Sedang Habis (0/{$total})";
                        }

                        $ready = (int) ($record->ready_units_count ?? 0);
                        $total = (int) ($record->operational_units_count ?? 0);

                        return $ready > 0
                            ? "Tersedia {$ready} / {$total} unit"
                            : "Dipinjam Semua (0/{$total})";
                    })
                    ->color(function (Asset $record): string {
                        $avail = $record->isBulkReturnable()
                            ? (int) ($record->bulk_available_sum ?? 0)
                            : (int) ($record->ready_units_count ?? 0);

                        return $avail > 0 ? 'success' : 'danger';
                    }),

                TextColumn::make('requires_approval')
                    ->label('Aturan Pinjam')
                    ->badge()
                    ->state(fn (Asset $record): string => $record->requires_approval ? 'Wajib ACC' : 'Langsung')
                    ->color(fn (Asset $record): string => $record->requires_approval ? 'warning' : 'success'),
            ])
            ->filters([
                SelectFilter::make('category_id')
                    ->label('Kategori')
                    ->options(fn (): array => AssetCategory::query()->orderBy('name')->pluck('name', 'id')->all()),

                Filter::make('only_available')
                    ->label('Hanya yang Tersedia')
                    ->toggle()
                    ->query(function (Builder $query): Builder {
                        return $query->where(function (Builder $w): void {
                            $w->whereHas('assetItems', fn (Builder $u) => $u
                                ->where('status', AssetItem::STATUS_AVAILABLE)
                                ->where('kondisi', 'baik'))
                                ->orWhereHas('bulkStocks', fn (Builder $b) => $b->where('available_qty', '>', 0));
                        });
                    }),
            ])
            ->emptyStateIcon('heroicon-o-cube')
            ->emptyStateHeading('Belum ada alat operasional yang cocok')
            ->emptyStateDescription('Coba ubah kata kunci pencarian atau pilih kategori lain.')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5);
    }

    private function getAvailabilityQuery(): Builder
    {
        return Asset::query()
            ->with('category')
            ->where(function (Builder $w): void {
                $w->whereHas('assetItems', fn (Builder $u) => $u
                    ->whereIn('status', [AssetItem::STATUS_AVAILABLE, AssetItem::STATUS_BORROWED])
                    ->where('kondisi', 'baik'))
                    ->orWhereHas('bulkStocks', fn (Builder $b) => $b->where('total_qty', '>', 0));
            })
            ->withCount([
                'assetItems as ready_units_count' => fn (Builder $u) => $u
                    ->where('status', AssetItem::STATUS_AVAILABLE)
                    ->where('kondisi', 'baik'),
                'assetItems as operational_units_count' => fn (Builder $u) => $u
                    ->whereIn('status', [AssetItem::STATUS_AVAILABLE, AssetItem::STATUS_BORROWED])
                    ->where('kondisi', 'baik'),
            ])
            ->withSum('bulkStocks as bulk_available_sum', 'available_qty')
            ->withSum('bulkStocks as bulk_total_sum', 'total_qty')
            ->orderByDesc('ready_units_count')
            ->orderByDesc('bulk_available_sum')
            ->orderBy('nama_alat');
    }
}
