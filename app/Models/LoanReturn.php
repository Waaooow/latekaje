<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanReturn extends Model
{
    public const STATUS_PENDING_VERIFICATION = 'menunggu_verifikasi';
    public const STATUS_VERIFIED = 'terverifikasi';
    public const STATUS_REJECTED = 'ditolak';

    protected $fillable = [
        'loan_id',
        'returned_by',
        'return_relation',
        'return_method',
        'status',
        'photo_path',
        'scanned_qr',
        'items_payload',
        'submitted_by',
        'submitted_at',
        'verified_by',
        'verified_at',
        'verification_note',
    ];

    protected function casts(): array
    {
        return [
            'items_payload' => 'array',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING_VERIFICATION;
    }

    public function isVerified(): bool
    {
        return $this->status === self::STATUS_VERIFIED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING_VERIFICATION => 'Menunggu Verifikasi',
            self::STATUS_VERIFIED => 'Terverifikasi',
            self::STATUS_REJECTED => 'Ditolak',
            default => (string) $this->status,
        };
    }

    public function totalItemsQty(): int
    {
        $total = 0;
        foreach ((array) ($this->items_payload ?? []) as $row) {
            $total += max(0, (int) ($row['qty'] ?? 0));
        }

        return $total;
    }
}
