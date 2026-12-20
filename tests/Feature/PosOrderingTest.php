<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| On-site ordering feature tests (POS: counter / dine-in / takeaway)
|--------------------------------------------------------------------------
|
| Written against the REAL routes in routes/pos.php and routes/sales.php
| (PosOrderController, TableQrController, SalesController) and the real
| services (PosService, ShiftService). Key contracts, verified in code:
|
|   POST /pos/orders {branch_id, channel, fulfillment, lines:[{item_id,
|       qty, variant_id?, addon_ids?, removed?, note?}], payment_method?,
|       payment_amount_minor?} -> 201 {order}
|       Lines are CHOICES only — PosService re-prices from the database.
|       A counter order is created in status "open" with a token number
|       ("001", "002", …); payment is recorded separately and does not
|       by itself close the tab.
|   POST /pos/orders/{order}/hold|resume -> 200 (a held tab IS an open tab)
|   POST /pos/orders/{target}/merge {from_order_id} -> 200 (source voided)
|   POST /pos/orders/{order}/split {order_item_ids} -> 200 {original, split}
|   POST /pos/orders/{order}/void {reason, manager_pin} -> 200
|       (PIN verified against ADMINS at the branch — ShiftService)
|   POST /pos/orders/{order}/discount {percent, manager_pin?} -> 200
|       (above the 10% limit without a valid manager PIN -> 403)
|   GET  /table/{qr_token} / POST /table/{qr_token}/orders
|       {customer_name, lines} -> 201 {order, table}
|   POST /sales/shifts {opening_cash_minor} -> 302 (redirect)
|   POST /sales/shifts/{shift}/close {counted_cash_minor, close_note?} -> 302
|   Phone orders: Livewire Sales\PhoneOrderEntry (no HTTP route).
|
| Money is integer minor units (PKR paisa). On-site totals have no
| delivery fee: 2 x Rs 850 burger = subtotal 170000, tax 16% = 27200,
| total 197200. Manager PIN is 1234 (see UserSeeder / tests/Pest.php).
*/

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Livewire\Sales\PhoneOrderEntry;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Shift;
use App\Services\OrderStateMachine;
use App\Services\PosService;
use App\Services\ShiftService;
use Illuminate\Support\Str;
use Livewire\Livewire;

function posMachine(): OrderStateMachine
{
    return new OrderStateMachine;
}

function posLines(int $itemId, int $qty = 2): array
{
    return [['item_id' => $itemId, 'qty' => $qty]];
}

function posOrderPayload(array $overrides = []): array
{
    return array_merge([
        'channel' => 'counter',
        'fulfillment' => 'dine_in',
        'lines' => [],
    ], $overrides);
}

/** A sales user + an admin (PIN holder) at the same branch. */
function posStaff(Branch $branch): array
{
    return [
        'sales' => makeUser('sales', ['branch_id' => $branch->id]),
        'admin' => makeUser('admin', ['branch_id' => $branch->id]),
    ];
}

// ---------------------------------------------------------------- Tier A

test('a counter order walks the full on-site flow to closed', function (): void {
    $sales = makeUser('sales');
    $item = makeItem();
    $order = makeOrder([
        'channel' => 'counter', 'fulfillment' => 'dine_in', 'status' => 'open',
        'salesperson_id' => $sales->id, 'token_number' => '001',
        'subtotal_minor' => 170000, 'tax_minor' => 27200, 'delivery_fee_minor' => 0, 'total_minor' => 197200,
    ]);
    addOrderItem($order, $item, 2);

    foreach (['sent_to_kitchen', 'preparing', 'ready', 'served', 'paid', 'closed'] as $next) {
        $order = posMachine()->transition($order, OrderStatus::from($next), $sales);
        expect($order->status)->toBe(OrderStatus::from($next));
    }

    expect($order->fresh()->status)->toBe(OrderStatus::Closed)
        ->and($order->statusHistory()->count())->toBe(6)
        ->and($order->token_number)->toBe('001');
});

test('a dine-in order is tied to its table and salesperson', function (): void {
    $branch = makeOpenBranch();
    $sales = makeUser('sales', ['branch_id' => $branch->id]);
    $table = makeTable($branch, ['number' => 'T-04']);
    $item = makeItem(['branch_id' => $branch->id]);

    $order = makeOrder([
        'channel' => 'dine_in', 'fulfillment' => 'dine_in', 'status' => 'open',
        'branch_id' => $branch->id, 'table_id' => $table->id, 'salesperson_id' => $sales->id,
        'subtotal_minor' => 85000, 'tax_minor' => 13600, 'delivery_fee_minor' => 0, 'total_minor' => 98600,
    ]);
    addOrderItem($order, $item, 1, ['special_note' => 'No onions']);

    expect($order->table->number)->toBe('T-04')
        ->and($order->salesperson->id)->toBe($sales->id)
        ->and($order->items()->first()->special_note)->toBe('No onions')
        ->and(Order::open()->where('id', $order->id)->exists())->toBeTrue();
});

test('pos service re-prices lines from the database and refuses dead items', function (): void {
    $branch = makeOpenBranch();
    $sales = makeUser('sales', ['branch_id' => $branch->id]);
    $item = makeItem(['branch_id' => $branch->id]);

    $order = app(PosService::class)->createOrder([
        'branch_id' => $branch->id,
        'channel' => 'counter',
        'fulfillment' => 'dine_in',
        'lines' => posLines($item->id, 2),
    ], $sales);

    expect($order->status)->toBe(OrderStatus::Open)
        ->and($order->token_number)->toBe('001')
        ->and($order->subtotal_minor)->toBe(170000)
        ->and($order->total_minor)->toBe(197200)
        ->and($order->salesperson_id)->toBe($sales->id);

    $dead = makeItem(['name' => 'Dead Burger', 'slug' => 'dead-'.Str::random(6), 'is_available' => false, 'branch_id' => $branch->id]);
    expect(fn () => app(PosService::class)->createOrder([
        'branch_id' => $branch->id, 'channel' => 'counter', 'fulfillment' => 'dine_in',
        'lines' => posLines($dead->id, 1),
    ], $sales))->toThrow(InvalidArgumentException::class, 'no longer available');
});

test('recording a cash payment marks it paid immediately; overpayment is refused', function (): void {
    $branch = makeOpenBranch();
    $sales = makeUser('sales', ['branch_id' => $branch->id]);
    $pos = app(PosService::class);
    $order = $pos->createOrder([
        'branch_id' => $branch->id, 'channel' => 'counter', 'fulfillment' => 'dine_in',
        'lines' => posLines(makeItem(['branch_id' => $branch->id])->id, 2),
    ], $sales);

    $payment = $pos->recordPayment($order, PaymentMethod::Cash, 197200, $sales);
    expect($payment->status->value)->toBe('paid')
        ->and($payment->method->value)->toBe('cash')
        ->and($pos->balanceDueMinor($order->fresh()))->toBe(0);

    expect(fn () => $pos->recordPayment($order->fresh(), PaymentMethod::Cash, 1, $sales))
        ->toThrow(InvalidArgumentException::class, 'exceeds the balance due');
});

test('a served tab that is paid in full moves to paid automatically', function (): void {
    $branch = makeOpenBranch();
    $sales = makeUser('sales', ['branch_id' => $branch->id]);
    $pos = app(PosService::class);
    $order = $pos->createOrder([
        'branch_id' => $branch->id, 'channel' => 'dine_in', 'fulfillment' => 'dine_in',
        'lines' => posLines(makeItem(['branch_id' => $branch->id])->id, 1),
    ], $sales);
    foreach (['sent_to_kitchen', 'preparing', 'ready', 'served'] as $next) {
        $order = posMachine()->transition($order, OrderStatus::from($next), $sales);
    }

    $pos->recordPayment($order, PaymentMethod::Cash, $order->total_minor, $sales);

    expect($order->fresh()->status)->toBe(OrderStatus::Paid);
});

test('voiding through the service creates pending refunds for paid payments', function (): void {
    $branch = makeOpenBranch();
    $sales = makeUser('sales', ['branch_id' => $branch->id]);
    $pos = app(PosService::class);
    $order = $pos->createOrder([
        'branch_id' => $branch->id, 'channel' => 'counter', 'fulfillment' => 'dine_in',
        'lines' => posLines(makeItem(['branch_id' => $branch->id])->id, 1),
    ], $sales);
    $pos->recordPayment($order, PaymentMethod::Cash, $order->total_minor, $sales);

    $voided = $pos->voidOrder($order->fresh(), 'Customer left without paying', $sales);

    expect($voided->status)->toBe(OrderStatus::Voided)
        ->and($voided->cancel_reason)->toBe('Customer left without paying');

    $this->assertDatabaseHas('refunds', [
        'order_id' => $order->id, 'status' => 'pending', 'amount_minor' => $order->total_minor,
    ]);
    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Order::class, 'subject_id' => $order->id, 'action' => 'order.voided',
    ]);
});

test('a manager PIN verifies only against admins at the same branch', function (): void {
    $branch = makeOpenBranch();
    $otherBranch = makeBranch(['slug' => 'dha-branch', 'name' => 'PredictChain DHA']);
    makeUser('admin', ['branch_id' => $branch->id]); // PIN 1234
    makeUser('admin', ['branch_id' => $otherBranch->id]);

    $shifts = app(ShiftService::class);

    expect($shifts->verifyManagerPin('1234', $branch->id))->toBeTrue()
        ->and($shifts->verifyManagerPin('0000', $branch->id))->toBeFalse()
        ->and($shifts->verifyManagerPin('', $branch->id))->toBeFalse();
});

test('open tabs list oldest first for a branch', function (): void {
    $branch = makeOpenBranch();
    $pos = app(PosService::class);
    $item = makeItem(['branch_id' => $branch->id]);

    $first = $pos->createOrder(['branch_id' => $branch->id, 'channel' => 'dine_in', 'fulfillment' => 'dine_in', 'lines' => posLines($item->id, 1)], null);
    $second = $pos->createOrder(['branch_id' => $branch->id, 'channel' => 'counter', 'fulfillment' => 'dine_in', 'lines' => posLines($item->id, 1)], null);

    $tabs = $pos->openTabs($branch->id);
    expect($tabs->pluck('id')->all())->toBe([$first->id, $second->id]);
});

// ---------------------------------------------------------------- Tier B

test('HTTP: a salesperson can take a counter order and take cash for it', function (): void {
    $branch = makeOpenBranch();
    ['sales' => $sales] = posStaff($branch);
    $item = makeItem(['branch_id' => $branch->id]);

    $response = $this->actingAs($sales)->postJson('/pos/orders', posOrderPayload([
        'branch_id' => $branch->id,
        'lines' => posLines($item->id, 2),
        'payment_method' => 'cash',
        'payment_amount_minor' => 197200,
    ]));

    $response->assertStatus(201);
    $order = Order::latest('id')->firstOrFail();

    expect($order->channel->value)->toBe('counter')
        ->and($order->salesperson_id)->toBe($sales->id)
        ->and($order->branch_id)->toBe($branch->id)
        ->and($order->subtotal_minor)->toBe(170000)
        ->and($order->tax_minor)->toBe(27200)
        ->and($order->total_minor)->toBe(197200)
        ->and($order->status)->toBe(OrderStatus::Open) // payment does not close the tab
        ->and($order->token_number)->toBe('001');

    $this->assertDatabaseHas('payments', [
        'order_id' => $order->id,
        'method' => 'cash',
        'status' => 'paid',
        'amount_minor' => 197200,
    ]);
});

test('HTTP: a counter order with a tampered client total is priced from the menu', function (): void {
    $branch = makeOpenBranch();
    ['sales' => $sales] = posStaff($branch);
    $item = makeItem(['branch_id' => $branch->id]);

    $this->actingAs($sales)->postJson('/pos/orders', posOrderPayload([
        'branch_id' => $branch->id,
        'lines' => posLines($item->id, 2),
        'total_minor' => 1, // ignored: lines are choices only, never prices
    ]))->assertStatus(201);

    expect(Order::latest('id')->firstOrFail()->total_minor)->toBe(197200);
});

test('HTTP: a guest can order from a table QR code without logging in', function (): void {
    $branch = makeOpenBranch();
    $table = makeTable($branch, ['number' => 'T-04']);
    $item = makeItem(['branch_id' => $branch->id]);

    $this->get('/table/'.$table->qr_token)->assertOk()->assertSee('T-04');

    $response = $this->postJson('/table/'.$table->qr_token.'/orders', [
        'customer_name' => 'Walk-in Guest',
        'special_note' => 'No onions',
        'lines' => [['item_id' => $item->id, 'qty' => 1, 'note' => 'No onions']],
    ]);

    $response->assertStatus(201)->assertJsonPath('table', 'T-04');
    $order = Order::latest('id')->firstOrFail();

    expect($order->channel->value)->toBe('dine_in')
        ->and($order->table_id)->toBe($table->id)
        ->and($order->status)->toBe(OrderStatus::Open)
        ->and($order->items()->first()->special_note)->toBe('No onions');
});

test('HTTP: an unknown QR token shows the branded 404 page', function (): void {
    $this->get('/table/'.Str::random(48))->assertStatus(404);
});

test('HTTP: a salesperson can hold a table tab and resume it unchanged', function (): void {
    $branch = makeOpenBranch();
    ['sales' => $sales] = posStaff($branch);
    $item = makeItem(['branch_id' => $branch->id]);
    $order = app(PosService::class)->createOrder([
        'branch_id' => $branch->id, 'channel' => 'dine_in', 'fulfillment' => 'dine_in',
        'lines' => posLines($item->id, 1),
    ], $sales);

    $this->actingAs($sales)->postJson('/pos/orders/'.$order->id.'/hold')
        ->assertOk()->assertJsonPath('held', true);
    $this->actingAs($sales)->postJson('/pos/orders/'.$order->id.'/resume')->assertOk();

    expect($order->fresh()->status)->toBe(OrderStatus::Open)
        ->and($order->fresh()->items()->count())->toBe(1);
});

test('HTTP: merging two table tabs moves the items and voids the source tab', function (): void {
    $branch = makeOpenBranch();
    ['sales' => $sales] = posStaff($branch);
    $item = makeItem(['branch_id' => $branch->id]);
    $pos = app(PosService::class);

    $source = $pos->createOrder(['branch_id' => $branch->id, 'channel' => 'dine_in', 'fulfillment' => 'dine_in', 'lines' => posLines($item->id, 1)], $sales);
    $target = $pos->createOrder(['branch_id' => $branch->id, 'channel' => 'dine_in', 'fulfillment' => 'dine_in', 'lines' => posLines($item->id, 1)], $sales);

    $this->actingAs($sales)->postJson('/pos/orders/'.$target->id.'/merge', [
        'from_order_id' => $source->id,
    ])->assertOk();

    expect($source->fresh()->status)->toBe(OrderStatus::Voided)
        ->and($target->fresh()->items()->count())->toBe(2)
        ->and($target->fresh()->subtotal_minor)->toBe(170000)
        ->and($target->fresh()->total_minor)->toBe(197200);
});

test('HTTP: splitting a bill moves the chosen lines into a new tab', function (): void {
    $branch = makeOpenBranch();
    ['sales' => $sales] = posStaff($branch);
    $item = makeItem(['branch_id' => $branch->id]);
    $fries = makeItem(['name' => 'Masala Fries', 'slug' => 'fries-'.Str::random(6), 'base_price_minor' => 45000, 'branch_id' => $branch->id]);
    $pos = app(PosService::class);

    $order = $pos->createOrder([
        'branch_id' => $branch->id, 'channel' => 'dine_in', 'fulfillment' => 'dine_in',
        'lines' => [['item_id' => $item->id, 'qty' => 2], ['item_id' => $fries->id, 'qty' => 1]],
    ], $sales);
    expect($order->subtotal_minor)->toBe(215000);

    $burgerLine = $order->items()->where('item_id', $item->id)->firstOrFail();

    $response = $this->actingAs($sales)->postJson('/pos/orders/'.$order->id.'/split', [
        'order_item_ids' => [$burgerLine->id],
    ]);
    $response->assertOk();

    $splitId = $response->json('split.id');
    $split = Order::findOrFail($splitId);
    expect($split->subtotal_minor)->toBe(170000)
        ->and($order->fresh()->subtotal_minor)->toBe(45000)
        ->and($split->subtotal_minor + $order->fresh()->subtotal_minor)->toBe(215000);
});

test('HTTP: voiding needs a reason and a correct manager PIN', function (): void {
    $branch = makeOpenBranch();
    ['sales' => $sales] = posStaff($branch);
    $order = app(PosService::class)->createOrder([
        'branch_id' => $branch->id, 'channel' => 'counter', 'fulfillment' => 'dine_in',
        'lines' => posLines(makeItem(['branch_id' => $branch->id])->id, 1),
    ], $sales);

    // Wrong PIN -> 403; missing reason -> 422.
    $this->actingAs($sales)->postJson('/pos/orders/'.$order->id.'/void', [
        'reason' => 'Customer left', 'manager_pin' => '0000',
    ])->assertStatus(403);
    expect($order->fresh()->status)->toBe(OrderStatus::Open);

    $this->actingAs($sales)->postJson('/pos/orders/'.$order->id.'/void', ['manager_pin' => '1234'])
        ->assertStatus(422)->assertJsonValidationErrors('reason');

    $this->actingAs($sales)->postJson('/pos/orders/'.$order->id.'/void', [
        'reason' => 'Customer left without paying', 'manager_pin' => '1234',
    ])->assertOk();

    expect($order->fresh()->status)->toBe(OrderStatus::Voided);
    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Order::class, 'subject_id' => $order->id, 'action' => 'order.voided',
    ]);
});

test('HTTP: a discount above the limit needs a manager PIN', function (): void {
    $branch = makeOpenBranch();
    ['sales' => $sales] = posStaff($branch);
    $order = app(PosService::class)->createOrder([
        'branch_id' => $branch->id, 'channel' => 'counter', 'fulfillment' => 'dine_in',
        'lines' => posLines(makeItem(['branch_id' => $branch->id])->id, 2),
    ], $sales);

    // 25% is above the 10% no-PIN limit.
    $this->actingAs($sales)->postJson('/pos/orders/'.$order->id.'/discount', ['percent' => 25])
        ->assertStatus(403);

    $this->actingAs($sales)->postJson('/pos/orders/'.$order->id.'/discount', [
        'percent' => 25, 'manager_pin' => '1234',
    ])->assertOk();

    $order = $order->fresh();
    expect($order->discount_minor)->toBe(42500) // 25% of 170000
        ->and($order->total_minor)->toBe(147900); // 127500 + 16% tax
});

test('HTTP: a discount within the limit works without a PIN', function (): void {
    $branch = makeOpenBranch();
    ['sales' => $sales] = posStaff($branch);
    $order = app(PosService::class)->createOrder([
        'branch_id' => $branch->id, 'channel' => 'counter', 'fulfillment' => 'dine_in',
        'lines' => posLines(makeItem(['branch_id' => $branch->id])->id, 2),
    ], $sales);

    $this->actingAs($sales)->postJson('/pos/orders/'.$order->id.'/discount', ['percent' => 10])
        ->assertOk();

    expect($order->fresh()->discount_minor)->toBe(17000);
});

test('HTTP: opening and closing a shift reconciles expected against counted cash', function (): void {
    $branch = makeOpenBranch();
    ['sales' => $sales] = posStaff($branch);
    $item = makeItem(['branch_id' => $branch->id]);

    $this->actingAs($sales)->post('/sales/shifts', ['opening_cash_minor' => 100000])
        ->assertRedirect(route('sales.dashboard'));

    $shift = Shift::where('user_id', $sales->id)->firstOrFail();
    expect($shift->isOpen())->toBeTrue();

    // One cash sale of Rs 1972 on this shift.
    $this->actingAs($sales)->postJson('/pos/orders', posOrderPayload([
        'branch_id' => $branch->id,
        'lines' => posLines($item->id, 2),
        'payment_method' => 'cash',
        'payment_amount_minor' => 197200,
    ]))->assertStatus(201);

    $this->actingAs($sales)->post('/sales/shifts/'.$shift->id.'/close', [
        'counted_cash_minor' => 100000 + 197200,
        'close_note' => 'End of lunch shift',
    ])->assertRedirect(route('sales.dashboard'));

    $shift = $shift->fresh();
    expect($shift->closed_at)->not->toBeNull()
        ->and($shift->expected_cash_minor)->toBe(297200)
        ->and($shift->counted_cash_minor)->toBe(297200)
        ->and($shift->cash_difference_minor)->toBe(0);
});

test('HTTP: closing a shift short without a note is refused', function (): void {
    $branch = makeOpenBranch();
    ['sales' => $sales] = posStaff($branch);

    $shift = app(ShiftService::class)->openShift($sales, $branch, 100000);

    expect(fn () => app(ShiftService::class)->closeShift($shift, 99900, null, $sales))
        ->toThrow(InvalidArgumentException::class, 'note is required');

    $closed = app(ShiftService::class)->closeShift($shift, 99900, 'Rs 1 coin missing from the drawer', $sales);
    expect($closed->cash_difference_minor)->toBe(-100);
});

test('Livewire: a phone order taken by sales creates a phone-channel order', function (): void {
    $branch = makeOpenBranch();
    ['sales' => $sales] = posStaff($branch);
    $item = makeItem(['branch_id' => $branch->id]);

    $test = Livewire::actingAs($sales)
        ->test(PhoneOrderEntry::class)
        ->set('customerName', 'Bilal Ahmed')
        ->set('customerPhone', '03009876543')
        ->set('fulfillment', 'delivery')
        ->set('deliveryAddress', 'Flat 3, Block 5, Gulshan-e-Iqbal')
        ->call('addItem', $item->id)
        ->call('submit')
        ->assertHasNoErrors();

    $order = Order::latest('id')->firstOrFail();
    expect($order->channel->value)->toBe('phone')
        ->and($order->salesperson_id)->toBe($sales->id)
        ->and($order->customer_phone)->toBe('03009876543')
        ->and($order->status)->toBe(OrderStatus::Received);

    $test->assertSet('submittedOrderNumber', $order->order_number);
});

test('Livewire: a phone order lookup fills in a returning customer', function (): void {
    $branch = makeOpenBranch();
    ['sales' => $sales] = posStaff($branch);
    $customer = Customer::create(['name' => 'Ayesha Khan', 'phone' => '03001234567']);
    $customer->addresses()->create([
        'label' => 'Home', 'address_line' => 'House 12, Street 4', 'area' => 'Gulshan', 'is_default' => true,
    ]);

    Livewire::actingAs($sales)
        ->test(PhoneOrderEntry::class)
        ->set('customerPhone', '03001234567')
        ->call('lookupCustomer')
        ->assertSet('customerName', 'Ayesha Khan')
        ->assertSet('deliveryAddress', 'House 12, Street 4');
});
