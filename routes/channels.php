<?php

declare(strict_types=1);

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Authorisation for the private channels OrderStatusChanged broadcasts
| on (see App\Events\OrderStatusChanged). Guests can never join a
| private channel — the public tracking page keeps polling for them,
| and staff/customer screens use these rules:
|
|   branch.{id}.orders — staff of that branch only. Kitchen, counter
|     and sales staff see their own branch's tickets; admins see any
|     branch. A staff member from another branch is denied.
|   order.{id} — the customer who placed the order (linked account),
|     branch staff for that order's branch, or an admin. Anyone else
|     (including staff from another branch) is denied.
|
| Disabled accounts (is_active = false) are denied everywhere.
*/

Broadcast::channel('branch.{branchId}.orders', function (User $user, $branchId): bool {
    if (! $user->is_active) {
        return false;
    }

    if ($user->hasRole('admin')) {
        return true;
    }

    if ($user->branch_id === null || $user->branch_id !== (int) $branchId) {
        return false;
    }

    return $user->can('kitchen.view') || $user->can('pos.use') || $user->can('orders.manage');
});

Broadcast::channel('order.{orderId}', function (User $user, $orderId): bool {
    if (! $user->is_active) {
        return false;
    }

    $order = Order::query()->find((int) $orderId);

    if ($order === null) {
        return false;
    }

    if ($user->hasRole('admin')) {
        return true;
    }

    // Branch staff for this order's branch (kitchen / counter / sales).
    if ($user->branch_id !== null && $user->branch_id === $order->branch_id
        && ($user->can('kitchen.view') || $user->can('pos.use') || $user->can('orders.manage'))) {
        return true;
    }

    // The customer who placed the order, via their linked account.
    return $order->customer !== null
        && $order->customer->user_id !== null
        && $order->customer->user_id === $user->id;
});
