<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderTransitionException;
use App\Services\OrderStateMachine;

describe('OrderStateMachine', function (): void {
    it('moves an online order through the happy path', function (): void {
        $order = makeOrder(['status' => 'pending_payment']);
        $machine = app(OrderStateMachine::class);

        $machine->transition($order, OrderStatus::Received);
        $machine->transition($order->fresh(), OrderStatus::Accepted);
        $machine->transition($order->fresh(), OrderStatus::Preparing);
        $machine->transition($order->fresh(), OrderStatus::Ready);
        $machine->transition($order->fresh(), OrderStatus::OutForDelivery);
        $machine->transition($order->fresh(), OrderStatus::Delivered);

        expect($order->fresh()->status)->toBe(OrderStatus::Delivered);
        expect($order->fresh()->delivered_at)->not->toBeNull();
        expect($order->fresh()->statusHistory)->toHaveCount(6);
    });

    it('moves an on-site order through the happy path', function (): void {
        $order = makeOrder(['channel' => 'counter', 'fulfillment' => 'dine_in', 'status' => 'open']);
        $machine = app(OrderStateMachine::class);

        foreach ([OrderStatus::SentToKitchen, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Served, OrderStatus::Paid, OrderStatus::Closed] as $to) {
            $machine->transition($order->fresh(), $to);
        }

        expect($order->fresh()->status)->toBe(OrderStatus::Closed);
    });

    it('rejects illegal transitions', function (): void {
        $order = makeOrder(['status' => 'received']);
        $machine = app(OrderStateMachine::class);

        // received -> preparing skips "accepted".
        $machine->transition($order, OrderStatus::Preparing);
    })->throws(InvalidOrderTransitionException::class);

    it('rejects cancellation once preparing has started', function (): void {
        $order = makeOrder(['status' => 'preparing']);

        app(OrderStateMachine::class)->transition($order, OrderStatus::Cancelled);
    })->throws(InvalidOrderTransitionException::class);

    it('allows cancellation before preparing', function (): void {
        $order = makeOrder(['status' => 'accepted']);

        $cancelled = app(OrderStateMachine::class)->transition($order, OrderStatus::Cancelled, null, 'Customer changed mind');

        expect($cancelled->status)->toBe(OrderStatus::Cancelled);
        expect($cancelled->cancelled_at)->not->toBeNull();
        expect($cancelled->cancel_reason)->toBe('Customer changed mind');
    });

    it('allows voiding an on-site order from any non-terminal status', function (): void {
        $order = makeOrder(['channel' => 'dine_in', 'fulfillment' => 'dine_in', 'status' => 'ready']);

        $voided = app(OrderStateMachine::class)->transition($order, OrderStatus::Voided);

        expect($voided->status)->toBe(OrderStatus::Voided);
    });

    it('writes one history row per transition with the actor', function (): void {
        $user = makeUser('sales');
        $order = makeOrder(['status' => 'received']);

        app(OrderStateMachine::class)->transition($order, OrderStatus::Accepted, $user, 'Accepted by phone');

        $history = $order->fresh()->statusHistory()->first();
        expect($history->from_status)->toBe('received');
        expect($history->to_status)->toBe('accepted');
        expect($history->changed_by)->toBe($user->id);
        expect($history->note)->toBe('Accepted by phone');
    });

    it('exposes the allowed transitions for each flow', function (): void {
        $online = makeOrder(['status' => 'received']);
        $onsite = makeOrder(['channel' => 'counter', 'status' => 'open']);

        expect(OrderStateMachine::allowedTransitions($online))->toBe([OrderStatus::Accepted, OrderStatus::Cancelled]);
        expect(OrderStateMachine::allowedTransitions($onsite))->toBe([OrderStatus::SentToKitchen, OrderStatus::Voided]);
    });
});
