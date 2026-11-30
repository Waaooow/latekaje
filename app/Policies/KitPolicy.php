<?php

namespace App\Policies;

use App\Models\Kit;
use App\Models\User;

class KitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ! $user->isBorrower();
    }

    public function view(User $user, Kit $kit): bool
    {
        return $user->is_active && ! $user->isBorrower();
    }

    public function create(User $user): bool
    {
        return $user->is_active && in_array($user->role, ['superadmin', 'admin', 'staff'], true);
    }

    public function update(User $user, Kit $kit): bool
    {
        return $user->is_active && in_array($user->role, ['superadmin', 'admin', 'staff'], true);
    }

    public function delete(User $user, Kit $kit): bool
    {
        return $user->is_active && in_array($user->role, ['superadmin', 'admin'], true);
    }
}
