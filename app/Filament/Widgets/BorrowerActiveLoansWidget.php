<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Loans\LoanResource;
use App\Models\Loan;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class BorrowerActiveLoansWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected static ?bool $isLazyLoaded = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->is_active && $user->isBorrower();
    }

    protected function getTableHeading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return 'Tanggungan & Pengajuan Aktif Saya';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->getScopedQuery())
            ->columns([
                TextColumn::make('loan_code')
                    ->label('Kode & Perangkat')
                    ->state(fn (Loan $record): string => $record->displayCode())
                    ->description(function (Loan $record): string {
                        $summary = $record->itemsSummary();
                        $progress = $record->returnProgressLabel();

                        return $progress ? "{$summary} · {$progress}" : $summary;
                    })
                    ->wrap(),

                TextColumn::make('loan_type')
                    ->label('Tipe')
                    ->badge()
                    ->state(fn (Loan $record): string => $record->loanTypeLabel())
                    ->color(fn (Loan $record): string => $record->isLongTerm() ? 'info' : 'gray')
                    ->description(fn (Loan $record): ?string => $record->isLongTerm() && $record->due_at
                        ? 'Jatuh tempo '.$record->due_at->format('d M Y')
                        : null),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Loan $record): string => $record->isOverdue()
                        ? 'Terlambat'
                        : $record->statusLabel())
                    ->color(fn (Loan $record): string => $record->statusColor()),

                TextColumn::make('tanggal_pinjam')
                    ->label('Waktu Pinjam')
                    ->since()
                    ->description(fn (Loan $record): ?string => $record->tanggal_pinjam?->format('d M Y H:i'))
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('return_loan')
                    ->label('Kembalikan')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('primary')
                    ->visible(fn (Loan $record): bool => $record->isActive())
                    ->url(fn (Loan $record): string => LoanResource::getUrl('return', ['record' => $record])),
            ])
            ->emptyStateIcon('heroicon-o-check-circle')
            ->emptyStateHeading('Tidak ada tanggungan alat aktif')
            ->emptyStateDescription('Semua pinjaman Anda sudah bersih. Klik tombol Pinjam Alat di atas bila membutuhkan perangkat praktik TJKT.')
            ->paginated([5, 10])
            ->defaultPaginationPageOption(5);
    }

    private function getScopedQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();

        $query = Loan::query()
            ->with(['assetItem.asset', 'items', 'pendingReturns'])
            ->whereIn('status', [
                Loan::STATUS_ACTIVE,
                Loan::STATUS_PENDING_APPROVAL,
                Loan::STATUS_PENDING_VERIFICATION,
            ])
            ->orderByRaw("CASE status WHEN 'aktif' THEN 1 WHEN 'menunggu_verifikasi' THEN 2 WHEN 'menunggu_acc' THEN 3 ELSE 4 END")
            ->latest('tanggal_pinjam');

        if (! $user || (! $user->code && ! $user->member_id)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $w) use ($user): void {
            if ($user->code) {
                $w->orWhere('code', $user->code);
            }
            if ($user->member_id) {
                $w->orWhere('member_id', $user->member_id);
            }
        });
    }
}
