<?php

namespace App\Filament\Resources\DamageTickets\Pages;

use App\Filament\Resources\DamageTickets\DamageTicketResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDamageTickets extends ListRecords
{
    protected static string $resource = DamageTicketResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Lapor Kerusakan / Buat Tiket'),
        ];
    }
}
