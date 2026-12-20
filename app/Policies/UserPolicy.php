<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

final class UserPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        // Admin bypasses every check EXCEPT delete: delete() carries the
        // never-delete-yourself rule, and before() returning true here
        // would silently defeat it.
        if ($ability === 'delete') {
            return null;
        }

        return $user->hasRole('admin') ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->can('staff.manage');
    }

    public function view(User $user, User $target): bool
    {
        return $user->can('staff.manage') || $user->id === $target->id;
    }

    public function create(User $user): bool
    {
        return $user->can('staff.manage');
    }

    public function update(User $user, User $target): bool
    {
        return $user->can('staff.manage');
    }

    public function delete(User $user, User $target): bool
    {
        return $user->can('staff.manage') && $user->id !== $target->id;
    }
}
