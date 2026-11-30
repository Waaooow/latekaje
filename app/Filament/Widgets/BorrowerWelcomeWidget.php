<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\ScanLookup;
use App\Filament\Resources\Loans\LoanResource;
use App\Models\Loan;
use App\Models\User;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;

class BorrowerWelcomeWidget extends Widget
{
    protected static ?int $sort = 1;

    protected static ?bool $isLazyLoaded = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.borrower-welcome-widget';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->is_active && $user->isBorrower();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        $activeCount = 0;
        $pendingApprovalCount = 0;
        $pendingVerificationCount = 0;
        $returnedCount = 0;
        $overdueLoan = null;

        if ($user) {
            $base = $this->scopedLoansQuery($user);

            $activeLoans = (clone $base)
                ->with(['assetItem.asset', 'items'])
                ->where('status', Loan::STATUS_ACTIVE)
                ->orderBy('tanggal_pinjam')
                ->get();

            $activeCount = $activeLoans->count();
            $pendingApprovalCount = (clone $base)->where('status', Loan::STATUS_PENDING_APPROVAL)->count();
            $pendingVerificationCount = (clone $base)->where('status', Loan::STATUS_PENDING_VERIFICATION)->count();
            $returnedCount = (clone $base)->where('status', Loan::STATUS_RETURNED)->count();

            $startOfToday = now()->startOfDay();
            $overdueLoan = $activeLoans->first(function (Loan $loan) use ($startOfToday): bool {
                if ($loan->isOverdue()) {
                    return true;
                }

                return ! $loan->isLongTerm()
                    && $loan->tanggal_pinjam !== null
                    && $loan->tanggal_pinjam->lt($startOfToday);
            });
        }

        $hour = (int) now()->format('G');
        $greeting = match (true) {
            $hour < 11 => 'Selamat Pagi',
            $hour < 15 => 'Selamat Siang',
            $hour < 18 => 'Selamat Sore',
            default => 'Selamat Malam',
        };

        return [
            'greeting' => $greeting,
            'userName' => $user?->name ?? 'Peminjam',
            'memberTypeLabel' => $user?->memberTypeLabel() ?? 'Peminjam',
            'borrowerGroup' => $user?->borrowerGroup(),
            'userCode' => $user?->code,
            'activeCount' => $activeCount,
            'pendingCount' => $pendingApprovalCount + $pendingVerificationCount,
            'pendingApprovalCount' => $pendingApprovalCount,
            'pendingVerificationCount' => $pendingVerificationCount,
            'returnedCount' => $returnedCount,
            'overdueLoan' => $overdueLoan,
            'overdueReturnUrl' => $overdueLoan ? LoanResource::getUrl('return', ['record' => $overdueLoan]) : null,
            'borrowUrl' => LoanResource::getUrl('create'),
            'scanLookupUrl' => ScanLookup::getUrl(),
            'loansIndexUrl' => LoanResource::getUrl('index'),
        ];
    }

    private function scopedLoansQuery(User $user): Builder
    {
        $query = Loan::query();

        if ($user->code || $user->member_id) {
            $query->where(function (Builder $w) use ($user): void {
                if ($user->code) {
                    $w->orWhere('code', $user->code);
                }
                if ($user->member_id) {
                    $w->orWhere('member_id', $user->member_id);
                }
            });
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }
}
