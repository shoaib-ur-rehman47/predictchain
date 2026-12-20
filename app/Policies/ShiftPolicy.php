<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Shift;
use App\Models\User;

/** A salesperson sees only their own shifts; admins see all. */
final class ShiftPolicy
{
    public function view(User $user, Shift $shift): bool
    {
        return $user->id === $shift->user_id
            || $user->role === 'admin'
            || $user->hasRole('admin');
    }

    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function close(User $user, Shift $shift): bool
    {
        return $user->id === $shift->user_id
            || $user->role === 'admin'
            || $user->hasRole('admin');
    }

    /** Listing / comparing other staff members' shifts. */
    public function viewOthers(User $user): bool
    {
        return $user->role === 'admin' || $user->hasRole('admin');
    }
}
