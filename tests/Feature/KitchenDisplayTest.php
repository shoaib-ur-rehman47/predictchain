<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Kitchen display (KDS) feature tests
|--------------------------------------------------------------------------
|
| Written against the REAL routes in routes/pos.php (KitchenController)
| and the KitchenDisplay Livewire component:
|
|   GET  /kitchen (auth + permission:kitchen.view|pos.use; the page
|        authorizes viewAnyKitchen — kitchen.view, orders.manage or
|        pos.use — so counter staff can watch the board too)
|   POST /kitchen/orders/{order}/bump (sent_to_kitchen -> preparing ->
|        ready -> served; anything else -> 422)
|
| The board itself (app/Livewire/Kitchen/KitchenDisplay.php) lists
| sent_to_kitchen / preparing / ready tickets for the viewer's branch,
| oldest first; a ticket is late after config('pos.kitchen_late_minutes',
| 15) minutes. A ticket is "late" when it has sat in preparing for
| longer than the item's prep time (default 15 minutes).
*/

use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Exceptions\InvalidOrderTransitionException;
use App\Livewire\Kitchen\KitchenDisplay;
use App\Models\Order;
use App\Services\OrderStateMachine;
use Illuminate\Support\Facades\Event;

function kdsMachine(): OrderStateMachine
{
    return new OrderStateMachine;
}

function kdsOrder(array $overrides = []): Order
{
    return makeOrder(array_merge([
        'channel' => 'online', 'status' => 'preparing',
    ], $overrides));
}

// ---------------------------------------------------------------- Tier A

test('the kitchen queue is the set of open orders, oldest first', function (): void {
    $old = kdsOrder(['status' => 'received']);
    // created_at is not fillable on Order, so update() silently ignores
    // it — backdate with forceFill so the ordering assertion is real.
    $old->forceFill(['created_at' => now()->subMinutes(20)])->save();
    $new = kdsOrder(['status' => 'preparing']);
    $done = makeOrder(['channel' => 'online', 'status' => 'delivered']);

    $queue = Order::open()->orderBy('created_at')->get();

    expect($queue->pluck('id')->all())->toBe([$old->id, $new->id])
        ->and($queue->pluck('id')->all())->not->toContain($done->id);
});

test('bumping a ticket moves preparing to ready and stamps ready_at', function (): void {
    $order = kdsOrder(['status' => 'preparing']);

    $bumped = kdsMachine()->transition($order, OrderStatus::Ready);

    expect($bumped->status)->toBe(OrderStatus::Ready)
        ->and($bumped->ready_at)->not->toBeNull()
        ->and($bumped->statusHistory()->latest('id')->first()->to_status)->toBe('ready');
});

test('bumping an order that is not preparing is rejected', function (): void {
    $order = kdsOrder(['status' => 'received']);

    expect(fn () => kdsMachine()->transition($order, OrderStatus::Ready))
        ->toThrow(InvalidOrderTransitionException::class);
    expect($order->fresh()->status)->toBe(OrderStatus::Received);
});

test('a ticket that sat in preparing past its prep time is late', function (): void {
    $item = makeItem(['prep_time_minutes' => 15]);
    $late = kdsOrder(['status' => 'preparing']);
    // created_at is not fillable on Order — see the note above.
    $late->forceFill(['created_at' => now()->subMinutes(16), 'updated_at' => now()->subMinutes(16)])->save();
    $onTime = kdsOrder(['status' => 'preparing']);

    $isLate = fn (Order $order): bool => $order->status === OrderStatus::Preparing
        && $order->created_at->diffInMinutes(now()) > $item->prep_time_minutes;

    expect($isLate($late->fresh()))->toBeTrue()
        ->and($isLate($onTime->fresh()))->toBeFalse();
});

test('the kitchen display component flags late tickets after fifteen minutes', function (): void {
    $component = new KitchenDisplay;
    $late = kdsOrder(['status' => 'preparing']);
    // created_at is not fillable on Order — see the note above.
    $late->forceFill(['created_at' => now()->subMinutes(16)])->save();
    $fresh = kdsOrder(['status' => 'preparing']);

    expect($component->isLate($late->fresh()))->toBeTrue()
        ->and($component->isLate($fresh->fresh()))->toBeFalse()
        ->and($component->ageMinutes($late->fresh()))->toBeGreaterThanOrEqual(16);
});

test('the full ticket timeline is readable from status history', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'pending_payment']);

    foreach ([OrderStatus::Received, OrderStatus::Accepted, OrderStatus::Preparing] as $next) {
        $order = kdsMachine()->transition($order, $next);
    }

    $timeline = $order->statusHistory()->orderBy('created_at')->pluck('to_status')->all();

    expect($timeline)->toBe(['received', 'accepted', 'preparing']);
});

test('a status change broadcasts on the branch channel and the order channel', function (): void {
    $order = kdsOrder(['status' => 'preparing']);
    $event = new OrderStatusChanged($order->fresh(), OrderStatus::Preparing);

    $channels = array_map(fn ($c) => (string) $c->name, $event->broadcastOn());

    expect($channels)->toContain('private-branch.'.$order->branch_id.'.orders')
        ->and($channels)->toContain('private-order.'.$order->id)
        ->and($event->broadcastAs())->toBe('order.status-changed');

    $payload = $event->broadcastWith();
    expect($payload['order_number'])->toBe($order->order_number)
        ->and($payload['to_status'])->toBe('preparing')
        ->and(array_key_exists('cost_price_minor', $payload))->toBeFalse() // no cost data leaks
        ->and(array_key_exists('customer_phone', $payload))->toBeFalse(); // no PII leaks
});

test('a status change dispatches the event the kitchen screen listens for', function (): void {
    Event::fake([OrderStatusChanged::class]);
    $order = kdsOrder(['status' => 'preparing']);

    kdsMachine()->transition($order, OrderStatus::Ready);

    Event::assertDispatched(OrderStatusChanged::class, function (OrderStatusChanged $event) use ($order): bool {
        return $event->order->is($order) && $event->fromStatus === OrderStatus::Preparing;
    });
});

test('kitchen tickets are scoped to their branch', function (): void {
    $branchA = makeBranch(['slug' => 'gulshan-main']);
    $branchB = makeBranch(['slug' => 'dha-branch', 'name' => 'PredictChain DHA']);

    $inA = kdsOrder(['branch_id' => $branchA->id]);
    $inB = kdsOrder(['branch_id' => $branchB->id]);

    $queueA = Order::open()->forBranch($branchA->id)->pluck('id')->all();

    expect($queueA)->toContain($inA->id)->and($queueA)->not->toContain($inB->id);
});

test('on-site tickets flow through the kitchen the same way', function (): void {
    $order = makeOrder(['channel' => 'dine_in', 'status' => 'sent_to_kitchen']);

    $order = kdsMachine()->transition($order, OrderStatus::Preparing);
    $order = kdsMachine()->transition($order, OrderStatus::Ready);

    expect($order->status)->toBe(OrderStatus::Ready);
});

// ---------------------------------------------------------------- Tier B

test('HTTP: the kitchen screen loads for kitchen staff and shows live tickets', function (): void {
    $branch = makeOpenBranch();
    $kitchen = makeUser('kitchen', ['branch_id' => $branch->id]);
    $order = kdsOrder(['branch_id' => $branch->id, 'status' => 'preparing']);
    addOrderItem($order, makeItem(['branch_id' => $branch->id]), 1);

    $this->actingAs($kitchen)->get('/kitchen')
        ->assertOk()
        ->assertSee($order->order_number);
});

test('HTTP: bumping a ticket from the kitchen screen advances it', function (): void {
    $branch = makeOpenBranch();
    $kitchen = makeUser('kitchen', ['branch_id' => $branch->id]);
    $order = kdsOrder(['branch_id' => $branch->id, 'status' => 'preparing']);

    $this->actingAs($kitchen)->postJson('/kitchen/orders/'.$order->id.'/bump')
        ->assertOk()
        ->assertJsonPath('order.status', 'ready');

    expect($order->fresh()->status)->toBe(OrderStatus::Ready);
});

test('HTTP: bumping walks sent_to_kitchen to preparing to ready to served', function (): void {
    $branch = makeOpenBranch();
    $kitchen = makeUser('kitchen', ['branch_id' => $branch->id]);
    $order = makeOrder(['channel' => 'dine_in', 'branch_id' => $branch->id, 'status' => 'sent_to_kitchen']);

    foreach (['preparing', 'ready', 'served'] as $next) {
        $this->actingAs($kitchen)->postJson('/kitchen/orders/'.$order->id.'/bump')->assertOk();
        expect($order->fresh()->status->value)->toBe($next);
    }
});

test('HTTP: bumping an order that cannot move returns 422', function (): void {
    $branch = makeOpenBranch();
    $kitchen = makeUser('kitchen', ['branch_id' => $branch->id]);
    $order = kdsOrder(['branch_id' => $branch->id, 'status' => 'received']);

    $this->actingAs($kitchen)->postJson('/kitchen/orders/'.$order->id.'/bump')
        ->assertStatus(422)
        ->assertJsonFragment(['message' => 'This order cannot be bumped from received.']);

    expect($order->fresh()->status)->toBe(OrderStatus::Received);
});

test('HTTP: counter staff can watch the kitchen board, customers cannot', function (): void {
    $branch = makeOpenBranch();
    $sales = makeUser('sales', ['branch_id' => $branch->id]);
    $customer = makeUser('customer', ['branch_id' => $branch->id]);

    // viewAnyKitchen allows kitchen.view, orders.manage and pos.use —
    // counter staff watch the board; customers are stopped by the
    // route middleware (permission:kitchen.view|pos.use).
    $this->actingAs($sales)->get('/kitchen')->assertOk();
    $this->actingAs($customer)->get('/kitchen')->assertForbidden();
});
