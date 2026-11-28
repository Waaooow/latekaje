<?php

namespace App\Models;

use App\Services\AssetCodeGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kit extends Model
{
    protected $fillable = [
        'code',
        'name',
        'location_id',
        'storage_spot',
        'description',
        'requires_approval',
        'is_active',
        'qr_printed_at',
        'qr_print_count',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'requires_approval' => 'boolean',
            'is_active' => 'boolean',
            'qr_printed_at' => 'datetime',
            'qr_print_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Kit $kit): void {
            if (blank($kit->code)) {
                $kit->code = AssetCodeGenerator::nextKitCode();
            }

            if (blank($kit->created_by) && auth()->id()) {
                $kit->created_by = auth()->id();
            }
        });
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(KitItem::class);
    }

    public function unitItems(): HasMany
    {
        return $this->hasMany(KitItem::class)->where('item_type', KitItem::TYPE_UNIT);
    }

    public function bulkItems(): HasMany
    {
        return $this->hasMany(KitItem::class)->where('item_type', KitItem::TYPE_BULK);
    }

    public function isQrPrinted(): bool
    {
        return $this->qr_printed_at !== null;
    }

    /**
     * Kit wajib ACC jika bendera kit aktif ATAU ada unit/wadah di dalamnya yang bertanda alat kritis.
     */
    public function needsApproval(): bool
    {
        if ($this->requires_approval) {
            return true;
        }

        $items = $this->relationLoaded('items')
            ? $this->items
            : $this->items()->with(['assetItem.asset', 'bulkStock.asset'])->get();

        foreach ($items as $kitItem) {
            if ($kitItem->item_type === KitItem::TYPE_UNIT && (bool) ($kitItem->assetItem?->asset?->requires_approval ?? false)) {
                return true;
            }
            if ($kitItem->item_type === KitItem::TYPE_BULK && (bool) ($kitItem->bulkStock?->asset?->requires_approval ?? false)) {
                return true;
            }
        }

        return false;
    }

    public function summaryLabel(): string
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        $units = $items->where('item_type', KitItem::TYPE_UNIT)->count();
        $bulks = $items->where('item_type', KitItem::TYPE_BULK)->count();

        $parts = [];
        if ($units > 0) {
            $parts[] = "{$units} unit";
        }
        if ($bulks > 0) {
            $parts[] = "{$bulks} wadah";
        }

        return $parts !== [] ? implode(' · ', $parts) : 'Kosong';
    }
}
