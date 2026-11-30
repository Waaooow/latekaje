<?php

namespace App\Filament\Resources\DamageTickets\Pages;

use App\Filament\Resources\DamageTickets\DamageTicketResource;
use App\Models\DamageTicket;
use App\Services\DamageTicketService;
use App\Services\SecureImageService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateDamageTicket extends CreateRecord
{
    protected static string $resource = DamageTicketResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        if (filled($data['photo_path'] ?? null) && is_string($data['photo_path'])) {
            $data['photo_path'] = SecureImageService::sanitizeStoredImage($data['photo_path'], 'local', 'damage-tickets');
        }

        /** @var DamageTicket $ticket */
        $ticket = DamageTicketService::createTicket($data, auth()->user());

        if (filled($data['diagnosis'] ?? null) || filled($data['resolution_note'] ?? null) || filled($data['repair_cost'] ?? null)) {
            $ticket->update([
                'diagnosis' => filled($data['diagnosis'] ?? null) ? trim((string) $data['diagnosis']) : null,
                'resolution_note' => filled($data['resolution_note'] ?? null) ? trim((string) $data['resolution_note']) : null,
                'repair_cost' => isset($data['repair_cost']) && $data['repair_cost'] !== '' && auth()->user()?->canViewFinancials()
                    ? (int) $data['repair_cost']
                    : null,
            ]);
        }

        return $ticket;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
