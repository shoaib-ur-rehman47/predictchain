<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\ActivityLogService;
use App\Services\NotificationService;

/**
 * Single writer of order_status_history: every status change gets a row
 * here, so the admin timeline is complete no matter which slice changed
 * the status. Voids, refunds and cancellations are also audit-logged.
 */
final class OrderObserver
{
    public function __construct(
        private readonly ActivityLogService $logs,
        private readonly NotificationService $notifications,
    ) {}

    public function updated(Order $order): void
    {
        if (! $order->wasChanged('status')) {
            return;
        }

        $from = $order->getOriginal('status');
        $to = $order->status;
        $fromValue = $from instanceof \BackedEnum ? $from->value : (string) $from;
        $toValue = $to instanceof \BackedEnum ? $to->value : (string) $to;

        // Single writer of order_status_history (see OrderObserver): the
        // state machine sets transitionChangedBy/transitionNote on the
        // model before saving; the observer records them here, so a
        // transition — and any other status change — writes exactly one
        // row, with the actor and note when the caller supplied them.
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => $fromValue,
            'to_status' => $toValue,
            'changed_by' => $order->transitionChangedBy ?? auth()->id(),
            'note' => $order->transitionNote,
        ]);

        if (in_array($toValue, ['voided', 'refunded', 'cancelled'], true)) {
            $this->logs->log(
                'orders.'.$toValue,
                $order,
                ['from' => $fromValue, 'to' => $toValue, 'reason' => $order->cancel_reason],
                "Order #{$order->order_number} {$toValue}.",
            );
        }

        // Customer-facing status updates (not for internal open/void states).
        if (! in_array($toValue, ['open', 'voided'], true)) {
            $this->notifications->orderStatusUpdated($order, $fromValue);
        }
    }
}
