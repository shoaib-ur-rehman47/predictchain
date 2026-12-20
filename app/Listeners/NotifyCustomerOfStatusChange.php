<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\OrderStatusChanged;
use App\Notifications\OrderStatusUpdated;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Notifies the customer when their order moves. Only customers linked to
 * a user account receive it (guest / phone orders have no notifiable user;
 * their status is visible on the tracking page instead). Uses the
 * OrderStatusUpdated notification from the online-ordering slice so the
 * mail copy stays identical across channels.
 */
final class NotifyCustomerOfStatusChange implements ShouldQueue
{
    public function handle(OrderStatusChanged $event): void
    {
        $user = $event->order->customer?->user;

        if ($user === null) {
            return;
        }

        $user->notify(new OrderStatusUpdated($event->order, $event->fromStatus->value));
    }
}
