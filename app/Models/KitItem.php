<?php

namespace App\Models;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KitItem extends Model
{
    public const TYPE_UNIT = 'unit';
    public const TYPE_BULK = 'bulk';

    protected $fillable = [
        'kit_id',
        'item_type',
        'asset_item_id',
        'bulk_stock_id',
        'quantity',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (KitItem $kitItem): void {
            $kit = $kitItem->kit;
            $label = $kitItem->displayLabel();

            ActivityLogger::log(
                'kit.member_added',
                "Menambahkan {$label} ke Kit ".($kit?->code ?? '#'.$kitItem->kit_id),
                $kit,
                [
                    'kit_id' => $kitItem->kit_id,
                    'item_type' => $kitItem->item_type,
                    'asset_item_id' => $kitItem->asset_item_id,
                    'bulk_stock_id' => $kitItem->bulk_stock_id,
                    'quantity' => $kitItem->quantity,
                ],
            );
        });

        static::deleted(function (KitItem $kitItem): void {
            $kit = $kitItem->kit;
            $label = $kitItem->displayLabel();

            ActivityLogger::log(
                'kit.member_removed',
                "Mengeluarkan {$label} dari Kit ".($kit?->code ?? '#'.$kitItem->kit_id),
                $kit,
                [
                    'kit_id' => $kitItem->kit_id,
                    'item_type' => $kitItem->item_type,
                    'asset_item_id' => $kitItem->asset_item_id,
                    'bulk_stock_id' => $kitItem->bulk_stock_id,
                    'quantity' => $kitItem->quantity,
                ],
            );
        });
    }

    public function kit(): BelongsTo
    {
        return $this->belongsTo(Kit::class);
    }

    public function assetItem(): BelongsTo
    {
        return $this->belongsTo(AssetItem::class);
    }

    public function bulkStock(): BelongsTo
    {
        return $this->belongsTo(BulkStock::class);
    }

    public function displayLabel(): string
    {
        if ($this->item_type === self::TYPE_BULK) {
            $name = $this->bulkStock?->label ?: ($this->bulkStock?->asset?->nama_alat ?? 'Wadah Massal');

            return "{$this->quantity}× {$name}";
        }

        $qr = $this->assetItem?->nomor_seri_atau_qr ?? 'Unit';
        $name = $this->assetItem?->asset?->nama_alat ?? '';

        return trim($qr.($name !== '' ? " ({$name})" : ''));
    }
}
