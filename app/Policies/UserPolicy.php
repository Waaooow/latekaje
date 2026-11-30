<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Daftar peran yang boleh dibuat/diberikan oleh pengguna yang sedang login.
     *
     * @return list<string>
     */
    public static function assignableRoles(?User $actor): array
    {
        if (! $actor || ! $actor->is_active) {
            return [];
        }

        return match ($actor->role) {
            'superadmin' => ['superadmin', 'admin', 'staff', 'assistant', 'users'],
            'admin' => ['staff', 'assistant', 'users'],
            'staff' => ['assistant', 'users'],
            default => [],
        };
    }

    public function viewAny(User $user): bool
    {
        return $user->is_active && in_array($user->role, ['superadmin', 'admin', 'staff'], true);
    }

    public function view(User $user, User $model): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return match ($user->role) {
            'superadmin' => true,
            'admin' => $model->role !== 'superadmin',
            'staff' => in_array($model->role, ['assistant', 'users'], true),
            default => false,
        };
    }

    public function create(User $user): bool
    {
        return $user->is_active && in_array($user->role, ['superadmin', 'admin', 'staff'], true);
    }

    public function update(User $user, User $model): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return match ($user->role) {
            'superadmin' => true,
            'admin' => in_array($model->role, ['staff', 'assistant', 'users'], true),
            'staff' => in_array($model->role, ['assistant', 'users'], true),
            default => false,
        };
    }

    public function delete(User $user, User $model): bool
    {
        if (! $user->is_active || $user->id === $model->id) {
            return false;
        }

        return match ($user->role) {
            'superadmin' => true,
            'admin' => in_array($model->role, ['staff', 'assistant', 'users'], true),
            default => false,
        };
    }
}
