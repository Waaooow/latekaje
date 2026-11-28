<?php

namespace App\Filament\Widgets;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class ActiveLoansTable extends BaseWidget
{
    protected static ?int $sort = 6;

    protected int | string | array $columnSpan = 1;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->is_active && ! $user->isBorrower();
    }

    protected function getTableHeading(): string | \Illuminate\Contracts\Support\Htmlable | null
    {
        return __('dashboard.active_heading');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                \App\Models\Loan::query()
                    ->with(['assetItem.asset', 'items'])
                    ->where('status', \App\Models\Loan::STATUS_ACTIVE)
                    ->latest('tanggal_pinjam')
            )
            ->columns([
                TextColumn::make('loan_code')
                    ->label(__('dashboard.col_qr'))
                    ->state(fn (\App\Models\Loan $record): string => $record->primaryCodeLabel())
                    ->description(fn (\App\Models\Loan $record): string => $record->itemsSummary())
                    ->searchable(),

                TextColumn::make('borrower_name')
                    ->label(__('dashboard.col_borrower'))
                    ->description(fn ($record) => $record->group)
                    ->searchable(),

                TextColumn::make('tanggal_pinjam')
                    ->label(__('dashboard.col_borrowed_since'))
                    ->since()
                    ->sortable(),
            ])
            ->paginated([5, 10])
            ->defaultPaginationPageOption(5);
    }
}
