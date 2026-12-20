<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\OrderStatusChanged;
use App\Services\ActivityLogService;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Audit trail for every status move. The order_status_history row is the
 * order timeline (written by OrderStateMachine in the same transaction);
 * this listener writes the global activity log used by the admin audit
 * screen, so price/void/refund/status changes are searchable in one place.
 */
final class LogOrderStatusChange implements ShouldQueue
{
    public function __construct(private readonly ActivityLogService $activity) {}

    public function handle(OrderStatusChanged $event): void
    {
        $this->activity->log(
            action: 'order.status.changed',
            subject: $event->order,
            changes: [
                'from' => $event->fromStatus->value,
                'to' => $event->order->status->value,
                'order_number' => $event->order->order_number,
            ],
            description: "Order #{$event->order->order_number} moved from {$event->fromStatus->value} to {$event->order->status->value}.",
        );
    }
}
