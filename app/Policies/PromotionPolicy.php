<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Promotion;
use App\Models\User;

final class PromotionPolicy
{
    public function before(User $user): ?bool
    {
        return $user->hasRole('admin') ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->can('promotions.manage');
    }

    public function view(User $user, Promotion $promotion): bool
    {
        return $user->can('promotions.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('promotions.manage');
    }

    public function update(User $user, Promotion $promotion): bool
    {
        return $user->can('promotions.manage');
    }

    public function delete(User $user, Promotion $promotion): bool
    {
        return $user->can('promotions.manage');
    }
}
