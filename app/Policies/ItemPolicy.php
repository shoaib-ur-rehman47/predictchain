<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

final class ItemPolicy
{
    public function before(User $user): ?bool
    {
        return $user->hasRole('admin') ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->can('menu.manage');
    }

    public function view(User $user): bool
    {
        return $user->can('menu.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('menu.manage');
    }

    public function update(User $user): bool
    {
        return $user->can('menu.manage');
    }

    public function delete(User $user): bool
    {
        return $user->can('menu.manage');
    }

    /** Cost prices are never visible outside admin — enforced here, not in views. */
    public function viewCostPrice(User $user): bool
    {
        return $user->hasRole('admin');
    }
}
