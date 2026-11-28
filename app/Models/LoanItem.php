<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanItem extends Model
{
    public const TYPE_UNIT = 'unit';
    public const TYPE_BULK = 'bulk';

    public const STATUS_PENDING_APPROVAL = 'menunggu_acc';
    public const STATUS_BORROWED = 'dipinjam';
    public const STATUS_RETURNED = 'kembali';
    public const STATUS_CANCELLED = 'dibatalkan';

    protected $fillable = [
        'loan_id',
        'item_type',
        'asset_item_id',
        'bulk_stock_id',
        'source_kit_id',
        'item_code_snapshot',
        'item_name_snapshot',
        'qty_borrowed',
        'qty_returned',
        'status',
        'returned_at',
        'return_condition',
        'return_notes',
    ];

    protected function casts(): array
    {
        return [
            'qty_borrowed' => 'integer',
            'qty_returned' => 'integer',
            'returned_at' => 'datetime',
        ];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function assetItem(): BelongsTo
    {
        return $this->belongsTo(AssetItem::class);
    }

    public function bulkStock(): BelongsTo
    {
        return $this->belongsTo(BulkStock::class);
    }

    public function sourceKit(): BelongsTo
    {
        return $this->belongsTo(Kit::class, 'source_kit_id');
    }

    public function isUnit(): bool
    {
        return $this->item_type === self::TYPE_UNIT;
    }

    public function isBulk(): bool
    {
        return $this->item_type === self::TYPE_BULK;
    }

    public function remainingQty(): int
    {
        return max(0, (int) $this->qty_borrowed - (int) $this->qty_returned);
    }
}
