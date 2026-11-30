<?php

namespace App\Models;

use App\Services\AssetCodeGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DamageTicket extends Model
{
    public const SEVERITY_LOW = 'ringan';
    public const SEVERITY_MEDIUM = 'sedang';
    public const SEVERITY_HIGH = 'berat';

    public const STATUS_REPORTED = 'dilaporkan';
    public const STATUS_IN_SERVICE = 'proses_servis';
    public const STATUS_RESOLVED = 'selesai';
    public const STATUS_RETIRED = 'afkir';

    protected $fillable = [
        'ticket_code',
        'asset_item_id',
        'bulk_stock_id',
        'loan_id',
        'loan_return_id',
        'severity',
        'status',
        'title',
        'description',
        'photo_path',
        'diagnosis',
        'resolution_note',
        'repair_cost',
        'reported_by',
        'assigned_to',
        'reported_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'repair_cost' => 'integer',
            'reported_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DamageTicket $ticket): void {
            if (blank($ticket->ticket_code)) {
                $ticket->ticket_code = AssetCodeGenerator::nextTicketCode();
            }
            if (blank($ticket->reported_at)) {
                $ticket->reported_at = now();
            }
            if (blank($ticket->reported_by) && auth()->id()) {
                $ticket->reported_by = auth()->id();
            }
        });
    }

    public static function severityOptions(): array
    {
        return [
            self::SEVERITY_LOW => 'Ringan (Perbaikan Lab)',
            self::SEVERITY_MEDIUM => 'Sedang (Butuh Sparepart / Servis)',
            self::SEVERITY_HIGH => 'Berat (Rusak Total / Kandidat Afkir)',
        ];
    }

    public static function statusOptions(): array
    {
        return [
            self::STATUS_REPORTED => 'Dilaporkan (Karantina)',
            self::STATUS_IN_SERVICE => 'Proses Servis',
            self::STATUS_RESOLVED => 'Selesai (Kembali Baik)',
            self::STATUS_RETIRED => 'Afkir / Hapus Buku',
        ];
    }

    public function assetItem(): BelongsTo
    {
        return $this->belongsTo(AssetItem::class);
    }

    public function bulkStock(): BelongsTo
    {
        return $this->belongsTo(BulkStock::class);
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function loanReturn(): BelongsTo
    {
        return $this->belongsTo(LoanReturn::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_REPORTED, self::STATUS_IN_SERVICE], true);
    }

    public function targetLabel(): string
    {
        if ($this->assetItem) {
            return $this->assetItem->displayLabel();
        }
        if ($this->bulkStock) {
            return "{$this->bulkStock->container_qr} — {$this->bulkStock->label}";
        }

        return '(barang dihapus)';
    }
}
