<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Services\PosService;
use Illuminate\Auth\Access\AuthorizationException;

describe('POS orders', function (): void {
    it('creates a counter order with server-computed totals and a token', function (): void {
        $branch = makeOpenBranch();
        $item = makeItem(['base_price_minor' => 85000]);
        $user = makeUser('sales', ['branch_id' => $branch->id]);

        $order = app(PosService::class)->createOrder([
            'branch_id' => $branch->id,
            'channel' => 'counter',
            'fulfillment' => 'dine_in',
            'lines' => [['item_id' => $item->id, 'qty' => 2]],
        ], $user);

        expect($order->status)->toBe(OrderStatus::Open);
        expect($order->token_number)->toBe('001');
        expect($order->subtotal_minor)->toBe(170000);
        // 16% tax on 170000 = 27200.
        expect($order->tax_minor)->toBe(27200);
        expect($order->total_minor)->toBe(197200);
        expect($order->items)->toHaveCount(1);
    });

    it('never trusts a client total: a price change is picked up at order time', function (): void {
        $branch = makeOpenBranch();
        $item = makeItem(['base_price_minor' => 85000]);
        $user = makeUser('sales', ['branch_id' => $branch->id]);
        $item->update(['base_price_minor' => 90000]);

        $order = app(PosService::class)->createOrder([
            'branch_id' => $branch->id,
            'channel' => 'counter',
            'fulfillment' => 'dine_in',
            'lines' => [['item_id' => $item->id, 'qty' => 1]],
        ], $user);

        expect($order->subtotal_minor)->toBe(90000);
    });

    it('refuses an unavailable item at order time', function (): void {
        $branch = makeOpenBranch();
        $item = makeItem(['is_available' => false]);
        $user = makeUser('sales', ['branch_id' => $branch->id]);

        app(PosService::class)->createOrder([
            'branch_id' => $branch->id,
            'channel' => 'counter',
            'fulfillment' => 'dine_in',
            'lines' => [['item_id' => $item->id, 'qty' => 1]],
        ], $user);
    })->throws(InvalidArgumentException::class);

    it('returns the same order for a repeated idempotency key', function (): void {
        $branch = makeOpenBranch();
        $item = makeItem();
        $user = makeUser('sales', ['branch_id' => $branch->id]);
        $pos = app(PosService::class);
        $data = [
            'branch_id' => $branch->id,
            'channel' => 'counter',
            'fulfillment' => 'dine_in',
            'idempotency_key' => 'offline-retry-1',
            'lines' => [['item_id' => $item->id, 'qty' => 1]],
        ];

        $first = $pos->createOrder($data, $user);
        $second = $pos->createOrder($data, $user);

        expect($second->id)->toBe($first->id);
        expect(Order::query()->where('idempotency_key', 'offline-retry-1')->count())->toBe(1);
    });

    it('rejects a discount above the limit without a manager PIN', function (): void {
        $branch = makeOpenBranch();
        $item = makeItem();
        $user = makeUser('sales', ['branch_id' => $branch->id]);
        $order = app(PosService::class)->createOrder([
            'branch_id' => $branch->id,
            'channel' => 'counter',
            'fulfillment' => 'dine_in',
            'lines' => [['item_id' => $item->id, 'qty' => 1]],
        ], $user);

        app(PosService::class)->applyDiscount($order, 25.0, false, $user);
    })->throws(AuthorizationException::class);

    it('splits a tab into a new open tab and reprices both', function (): void {
        $branch = makeOpenBranch();
        $item = makeItem(['base_price_minor' => 10000]);
        $user = makeUser('sales', ['branch_id' => $branch->id]);
        $pos = app(PosService::class);
        $order = $pos->createOrder([
            'branch_id' => $branch->id,
            'channel' => 'dine_in',
            'fulfillment' => 'dine_in',
            'lines' => [
                ['item_id' => $item->id, 'qty' => 1],
                ['item_id' => $item->id, 'qty' => 3],
            ],
        ], $user);

        $split = $pos->splitBill($order, [$order->items()->first()->id], $user);

        expect($split->status)->toBe(OrderStatus::Open);
        expect($split->subtotal_minor)->toBe(10000);
        expect($order->fresh()->subtotal_minor)->toBe(30000);
    });

    it('voids with a reason and queues refunds for paid payments', function (): void {
        $branch = makeOpenBranch();
        $item = makeItem();
        $user = makeUser('sales', ['branch_id' => $branch->id]);
        $pos = app(PosService::class);
        $order = $pos->createOrder([
            'branch_id' => $branch->id,
            'channel' => 'counter',
            'fulfillment' => 'dine_in',
            'lines' => [['item_id' => $item->id, 'qty' => 1]],
        ], $user);
        $pos->recordPayment($order, PaymentMethod::Cash, $order->total_minor, $user);

        $voided = $pos->voidOrder($order->fresh(), 'Wrong item rung up', $user);

        expect($voided->status)->toBe(OrderStatus::Voided);
        expect($voided->refunds)->toHaveCount(1);
        expect($voided->refunds->first()->status)->toBe('pending');
    });

    it('keeps a salesperson from voiding without a manager PIN via HTTP', function (): void {
        $branch = makeOpenBranch();
        $item = makeItem();
        $sales = makeUser('sales', ['branch_id' => $branch->id]);
        $order = app(PosService::class)->createOrder([
            'branch_id' => $branch->id,
            'channel' => 'counter',
            'fulfillment' => 'dine_in',
            'lines' => [['item_id' => $item->id, 'qty' => 1]],
        ], $sales);

        $this->actingAs($sales)->postJson("/pos/orders/{$order->id}/void", [
            'reason' => 'Test void',
            'manager_pin' => '9999',
        ])->assertForbidden();
    });
});
