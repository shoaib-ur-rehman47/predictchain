<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Exceptions\InvalidOrderTransitionException;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only place an order changes status. Every caller — POS, kitchen,
 * sales panel, webhooks, admin — goes through here so an illegal move is
 * impossible to write by accident.
 *
 * Rules encoded here:
 *  - Online/phone flow: pending_payment -> received -> accepted -> preparing
 *    -> ready -> out_for_delivery -> delivered -> refunded. Cancellation is
 *    only possible before "preparing" (received / accepted).
 *  - On-site flow (dine_in / counter / takeaway): open -> sent_to_kitchen
 *    -> preparing -> ready -> served -> paid -> closed. Any non-terminal
 *    on-site status can be voided (void needs a reason + manager PIN, which
 *    the caller enforces before calling transition()).
 *  - Every transition writes one order_status_history row inside the same
 *    transaction as the status update, stamps the lifecycle timestamps, and
 *    dispatches OrderStatusChanged after commit (Reverb broadcast + audit
 *    log + customer notification happen in its listeners).
 */
final class OrderStateMachine
{
    /** @var array<string, list<string>> status value => allowed next status values */
    private const ONLINE_TRANSITIONS = [
        'pending_payment' => ['received', 'cancelled'],
        'received' => ['accepted', 'cancelled'],
        'accepted' => ['preparing', 'cancelled'],
        'preparing' => ['ready'],
        'ready' => ['out_for_delivery', 'delivered'],
        'out_for_delivery' => ['delivered'],
        'delivered' => ['refunded'],
        'cancelled' => [],
        'refunded' => [],
    ];

    /** @var array<string, list<string>> */
    private const ON_SITE_TRANSITIONS = [
        'open' => ['sent_to_kitchen', 'voided'],
        'sent_to_kitchen' => ['preparing', 'voided'],
        'preparing' => ['ready', 'voided'],
        'ready' => ['served', 'voided'],
        'served' => ['paid', 'voided'],
        'paid' => ['closed', 'voided'],
        'closed' => [],
        'voided' => [],
    ];

    public static function isOnlineChannel(OrderChannel $channel): bool
    {
        return in_array($channel, [OrderChannel::Online, OrderChannel::Phone], true);
    }

    /** @return list<OrderStatus> */
    public static function allowedTransitions(Order $order): array
    {
        $map = self::isOnlineChannel($order->channel) ? self::ONLINE_TRANSITIONS : self::ON_SITE_TRANSITIONS;

        return array_map(
            static fn (string $value): OrderStatus => OrderStatus::from($value),
            $map[$order->status->value] ?? [],
        );
    }

    public static function canTransition(Order $order, OrderStatus $to): bool
    {
        return in_array($to, self::allowedTransitions($order), true);
    }

    /**
     * @throws InvalidOrderTransitionException
     */
    public function transition(Order $order, OrderStatus $to, ?User $actor = null, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $to, $actor, $note): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $from = $locked->status;

            if ($from === $to) {
                return $locked;
            }

            if (! self::canTransition($locked, $to)) {
                throw InvalidOrderTransitionException::illegal($locked, $from, $to);
            }

            $locked->status = $to;
            $locked->transitionChangedBy = $actor?->id;
            $locked->transitionNote = $note;
            $this->stampLifecycle($locked, $to, $note);
            $locked->save();

            // History is written by OrderObserver (the single writer) when
            // this save fires the `updated` event — it reads the actor and
            // note from the transition* properties above. Writing a row
            // here as well doubled every transition (12 rows for 6 moves).

            // Broadcast only after the row + history are committed, so a
            // kitchen screen can never see a status the database lacks.
            DB::afterCommit(fn () => OrderStatusChanged::dispatch($locked->fresh(), $from));

            return $locked->fresh();
        });
    }

    private function stampLifecycle(Order $order, OrderStatus $to, ?string $note): void
    {
        match ($to) {
            OrderStatus::Accepted => $order->accepted_at ??= now(),
            OrderStatus::Ready => $order->ready_at ??= now(),
            OrderStatus::Delivered => $order->delivered_at ??= now(),
            OrderStatus::Cancelled => (function () use ($order, $note): void {
                $order->cancelled_at ??= now();
                $order->cancel_reason = $note ?? $order->cancel_reason;
            })(),
            default => null,
        };
    }
}
