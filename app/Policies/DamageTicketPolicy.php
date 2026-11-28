<?php

namespace App\Policies;

use App\Models\DamageTicket;
use App\Models\User;

class DamageTicketPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ! $user->isBorrower();
    }

    public function view(User $user, DamageTicket $ticket): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if (! $user->isBorrower()) {
            return true;
        }

        return (int) $ticket->reported_by === (int) $user->id
            || ($ticket->loan !== null && $user->ownsLoan($ticket->loan));
    }

    public function create(User $user): bool
    {
        return $user->is_active && ! $user->isBorrower();
    }

    public function update(User $user, DamageTicket $ticket): bool
    {
        return $user->is_active && in_array($user->role, ['superadmin', 'admin', 'staff', 'assistant'], true);
    }

    public function delete(User $user, DamageTicket $ticket): bool
    {
        return $user->is_active && in_array($user->role, ['superadmin', 'admin'], true);
    }

    public function retire(User $user, ?DamageTicket $ticket = null): bool
    {
        return $user->is_active && in_array($user->role, ['superadmin', 'admin'], true);
    }
}
