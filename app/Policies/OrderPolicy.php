<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

final class OrderPolicy
{
    public function before(User $user): ?bool
    {
        return $user->hasRole('admin') ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->can('orders.manage') || $user->can('orders.view.own');
    }

    public function view(User $user, Order $order): bool
    {
        if ($user->can('orders.manage')) {
            return true;
        }

        // Kitchen staff see every order at their branch — the display
        // screen is useless otherwise — but never cost prices (see
        // viewCostPrice) and never another branch.
        if ($user->can('kitchen.view') && $user->branch_id !== null && $user->branch_id === $order->branch_id) {
            return true;
        }

        // Riders see only the deliveries assigned to them (rider_id),
        // never another rider's orders and never unassigned orders.
        if ($user->hasRole('rider') && $order->rider_id !== null && $order->rider_id === $user->id) {
            return true;
        }

        // Sales staff see only their own orders.
        return $user->can('orders.view.own') && $order->salesperson_id === $user->id;
    }

    /** The shared incoming online queue: unassigned orders at the branch. */
    public function viewIncomingQueue(User $user, Order $order): bool
    {
        return $user->can('pos.use')
            && $order->salesperson_id === null
            && $user->branch_id !== null
            && $user->branch_id === $order->branch_id;
    }

    public function update(User $user, ?Order $order = null): bool
    {
        if ($user->can('orders.manage')) {
            return true;
        }

        // Counter staff act on orders at their own branch (POS, accept,
        // kitchen bump). Money actions on top (void, discount above the
        // limit) additionally require a manager PIN — enforced in the
        // controller / service, not here.
        if ($order === null) {
            return $user->can('pos.use') || $user->can('kitchen.view');
        }

        return ($user->can('pos.use') || $user->can('kitchen.view'))
            && $user->branch_id !== null
            && $user->branch_id === $order->branch_id;
    }

    public function refund(User $user): bool
    {
        return $user->can('refunds.process');
    }

    public function void(User $user, ?Order $order = null): bool
    {
        return $this->update($user, $order);
    }

    /** Discount within the no-PIN limit; the PIN gate lives in PosService. */
    public function applyDiscount(User $user, ?Order $order = null): bool
    {
        return $this->update($user, $order);
    }

    /** Kitchen screen access (page + bump). */
    public function viewAnyKitchen(User $user): bool
    {
        return $user->can('kitchen.view') || $user->can('orders.manage') || $user->can('pos.use');
    }

    public function bump(User $user, Order $order): bool
    {
        return $this->viewAnyKitchen($user) && $this->view($user, $order);
    }

    /** Cost prices are never visible to sales, kitchen or rider staff. */
    public function viewCostPrice(User $user): bool
    {
        return $user->can('orders.manage');
    }

    /** Another salesperson's sales figures / commission. */
    public function viewSalespersonFigures(User $user, User $salesperson): bool
    {
        return $user->id === $salesperson->id || $user->can('orders.manage');
    }
}
