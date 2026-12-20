<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| OrderStateMachine unit tests — written against the REAL class in
| app/Services/OrderStateMachine.php (Slice 3) and the Order model's
| isCancellable() / statusHistory() relation.
|--------------------------------------------------------------------------
|
| Real API:
|   OrderStateMachine::allowedTransitions(Order $order): OrderStatus[]
|   OrderStateMachine::canTransition(Order $order, OrderStatus $to): bool
|   (new OrderStateMachine)->transition(Order $order, OrderStatus $to,
|       ?User $actor = null, ?string $note = null): Order
|       - throws App\Exceptions\InvalidOrderTransitionException
|       - writes one order_status_history row, stamps lifecycle dates,
|         dispatches App\Events\OrderStatusChanged (props: order, fromStatus)
|   Order::isCancellable(): bool — false once the kitchen has started
|       (preparing+) or the order is terminal/served/paid.
|
| Online/phone flow: pending_payment -> received -> accepted -> preparing
|   -> ready -> out_for_delivery|delivered -> delivered -> refunded
|   (cancelled from pending_payment / received / accepted only)
| On-site flow (dine_in / counter / takeaway): open -> sent_to_kitchen
|   -> preparing -> ready -> served -> paid -> closed
|   (voided from any non-terminal on-site status)
*/

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Exceptions\InvalidOrderTransitionException;
use App\Services\OrderStateMachine;
use Illuminate\Support\Facades\Event;

function machine(): OrderStateMachine
{
    return new OrderStateMachine;
}

test('online flow allows every legal transition in order', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'pending_payment']);

    foreach (['received', 'accepted', 'preparing', 'ready', 'out_for_delivery', 'delivered'] as $next) {
        $order = machine()->transition($order, OrderStatus::from($next));
        expect($order->status)->toBe(OrderStatus::from($next));
    }

    expect($order->fresh()->status)->toBe(OrderStatus::Delivered)
        ->and($order->statusHistory()->count())->toBe(6);
});

test('on-site flow allows every legal transition in order', function (): void {
    $order = makeOrder(['channel' => 'counter', 'fulfillment' => 'dine_in', 'status' => 'open']);

    foreach (['sent_to_kitchen', 'preparing', 'ready', 'served', 'paid', 'closed'] as $next) {
        $order = machine()->transition($order, OrderStatus::from($next));
        expect($order->status)->toBe(OrderStatus::from($next));
    }

    expect($order->fresh()->status)->toBe(OrderStatus::Closed);
});

test('a ready online order may go straight to delivered (pickup)', function (): void {
    $order = makeOrder(['channel' => 'online', 'fulfillment' => 'pickup', 'status' => 'ready']);

    expect(machine()->transition($order, OrderStatus::Delivered)->status)->toBe(OrderStatus::Delivered);
});

test('dine-in and takeaway use the on-site flow, phone uses the online flow', function (): void {
    $dineIn = makeOrder(['channel' => 'dine_in', 'status' => 'open']);
    $takeaway = makeOrder(['channel' => 'takeaway', 'status' => 'open']);
    $phone = makeOrder(['channel' => 'phone', 'status' => 'pending_payment']);

    expect(OrderStateMachine::allowedTransitions($dineIn))->toContain(OrderStatus::SentToKitchen)
        ->and(OrderStateMachine::allowedTransitions($takeaway))->toContain(OrderStatus::SentToKitchen)
        ->and(OrderStateMachine::allowedTransitions($phone))->toContain(OrderStatus::Received);
});

test('illegal transitions throw and leave the order untouched', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'received']);

    expect(fn () => machine()->transition($order, OrderStatus::Delivered))
        ->toThrow(InvalidOrderTransitionException::class, 'cannot move from "received" to "delivered"');

    expect($order->fresh()->status)->toBe(OrderStatus::Received)
        ->and($order->statusHistory()->count())->toBe(0);
});

test('terminal states cannot transition anywhere', function (): void {
    // 'delivered' is NOT in this list: a delivered order can still be
    // refunded (delivered -> refunded is a real, money-moving operation;
    // see the test below). It can never be cancelled or re-accepted.
    foreach (['cancelled', 'refunded'] as $terminal) {
        $order = makeOrder(['channel' => 'online', 'status' => $terminal]);
        expect(OrderStateMachine::allowedTransitions($order))->toBeEmpty()
            ->and(OrderStateMachine::canTransition($order, OrderStatus::Received))->toBeFalse();
    }

    $delivered = makeOrder(['channel' => 'online', 'status' => 'delivered']);
    expect(OrderStateMachine::allowedTransitions($delivered))->toBe([OrderStatus::Refunded])
        ->and(OrderStateMachine::canTransition($delivered, OrderStatus::Cancelled))->toBeFalse()
        ->and(OrderStateMachine::canTransition($delivered, OrderStatus::Received))->toBeFalse();

    foreach (['closed', 'voided'] as $terminal) {
        $order = makeOrder(['channel' => 'counter', 'status' => $terminal]);
        expect(OrderStateMachine::allowedTransitions($order))->toBeEmpty();
    }
});

test('an online order can be cancelled before preparing but not after', function (): void {
    $early = makeOrder(['channel' => 'online', 'status' => 'accepted']);
    expect($early->isCancellable())->toBeTrue();

    $cancelled = machine()->transition($early, OrderStatus::Cancelled, note: 'Customer changed mind');
    expect($cancelled->status)->toBe(OrderStatus::Cancelled)
        ->and($cancelled->cancel_reason)->toBe('Customer changed mind')
        ->and($cancelled->cancelled_at)->not->toBeNull();

    $late = makeOrder(['channel' => 'online', 'status' => 'preparing']);
    expect($late->isCancellable())->toBeFalse()
        ->and(fn () => machine()->transition($late, OrderStatus::Cancelled))
        ->toThrow(InvalidOrderTransitionException::class);
});

test('a refunded order only follows delivered', function (): void {
    $delivered = makeOrder(['channel' => 'online', 'status' => 'delivered']);
    expect(machine()->transition($delivered, OrderStatus::Refunded)->status)->toBe(OrderStatus::Refunded);

    $ready = makeOrder(['channel' => 'online', 'status' => 'ready']);
    expect(fn () => machine()->transition($ready, OrderStatus::Refunded))
        ->toThrow(InvalidOrderTransitionException::class);
});

test('an on-site order can be voided from open, preparing, served and paid', function (): void {
    foreach (['open', 'preparing', 'served', 'paid'] as $from) {
        $order = makeOrder(['channel' => 'counter', 'status' => $from]);
        expect(machine()->transition($order, OrderStatus::Voided)->status)->toBe(OrderStatus::Voided);
    }

    $closed = makeOrder(['channel' => 'counter', 'status' => 'closed']);
    expect(fn () => machine()->transition($closed, OrderStatus::Voided))
        ->toThrow(InvalidOrderTransitionException::class);
});

test('a transition to the current status is a no-op and writes no history', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'received']);

    $same = machine()->transition($order, OrderStatus::Received);

    expect($same->status)->toBe(OrderStatus::Received)
        ->and($order->statusHistory()->count())->toBe(0);
});

test('every transition writes a history row and dispatches an event', function (): void {
    Event::fake([OrderStatusChanged::class]);

    $user = makeUser('sales');
    $order = makeOrder(['channel' => 'online', 'status' => 'received']);

    machine()->transition($order, OrderStatus::Accepted, $user, 'Accepted at counter');

    Event::assertDispatched(OrderStatusChanged::class, function (OrderStatusChanged $event) use ($order): bool {
        return $event->order->is($order)
            && $event->fromStatus === OrderStatus::Received
            && $event->order->status === OrderStatus::Accepted;
    });

    $this->assertDatabaseHas('order_status_history', [
        'order_id' => $order->id,
        'from_status' => 'received',
        'to_status' => 'accepted',
        'changed_by' => $user->id,
        'note' => 'Accepted at counter',
    ]);
});

test('lifecycle timestamps are stamped on accept, ready and deliver', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'received']);

    $order = machine()->transition($order, OrderStatus::Accepted);
    expect($order->accepted_at)->not->toBeNull();

    $order = machine()->transition($order, OrderStatus::Preparing);
    $order = machine()->transition($order, OrderStatus::Ready);
    expect($order->ready_at)->not->toBeNull();

    $order = machine()->transition($order, OrderStatus::Delivered);
    expect($order->delivered_at)->not->toBeNull();
});

test('canTransition mirrors the allowed-transition list', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'preparing']);

    expect(OrderStateMachine::canTransition($order, OrderStatus::Ready))->toBeTrue()
        ->and(OrderStateMachine::canTransition($order, OrderStatus::Received))->toBeFalse()
        ->and(OrderStateMachine::canTransition($order, OrderStatus::Delivered))->toBeFalse();
});

test('OrderStatus enum reports terminal states correctly', function (): void {
    expect(OrderStatus::Delivered->isTerminal())->toBeTrue()
        ->and(OrderStatus::Preparing->isTerminal())->toBeFalse()
        ->and(OrderStatus::Closed->isTerminal())->toBeTrue();
});

test('OrderChannel enum covers all five channels from the brief', function (): void {
    expect(OrderChannel::cases())->toHaveCount(5)
        ->and(array_map(fn (OrderChannel $c): string => $c->value, OrderChannel::cases()))
        ->toBe(['online', 'dine_in', 'counter', 'takeaway', 'phone']);
});
