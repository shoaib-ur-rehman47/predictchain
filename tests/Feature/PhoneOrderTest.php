<?php

declare(strict_types=1);

/*
| POST /sales/phone-orders — the HTTP entry point for phone orders.
| Same service (PosService) and validation (PhoneOrderRequest) as the
| PhoneOrderEntry Livewire screen, so a phone order prices and behaves
| identically whichever way it is taken. Channel is always "phone".
*/

use App\Models\Customer;
use App\Models\Order;

function phoneOrderPayload(array $overrides = []): array
{
    $item = $overrides['item'] ?? makeItem();
    unset($overrides['item']);
    $branch = $overrides['branch'] ?? makeBranch();
    unset($overrides['branch']);

    return array_merge([
        'branch_id' => $branch->id,
        'fulfillment' => 'delivery',
        'customer_name' => 'Phone Customer',
        'customer_phone' => '03001112222',
        'delivery_address' => 'House 5, Street 2, Gulshan-e-Iqbal, Karachi',
        'lines' => [['item_id' => $item->id, 'qty' => 2]],
    ], $overrides);
}

test('a salesperson can create a phone order over HTTP', function (): void {
    $branch = makeOpenBranch();
    $sales = makeUser('sales', ['branch_id' => $branch->id]);
    $item = makeItem();

    $response = $this->actingAs($sales)->postJson(
        '/sales/phone-orders',
        phoneOrderPayload(['branch' => $branch, 'item' => $item]),
    );

    $response->assertCreated()
        ->assertJsonPath('order.channel', 'phone')
        ->assertJsonPath('order.fulfillment', 'delivery')
        ->assertJsonPath('order.status', 'received')
        ->assertJsonPath('order.customer_name', 'Phone Customer')
        ->assertJsonPath('order.totals.subtotal_minor', 170000)
        ->assertJsonPath('order.totals.total_minor', 212200);

    $order = Order::query()->where('channel', 'phone')->firstOrFail();
    expect($order->salesperson_id)->toBe($sales->id)
        ->and($order->customer_phone)->toBe('03001112222');

    // The customer is created (or found) by phone, as in the panel.
    expect(Customer::query()->where('phone', '03001112222')->exists())->toBeTrue();
});

test('a phone order is priced from the database, never from the client', function (): void {
    $branch = makeOpenBranch();
    $sales = makeUser('sales', ['branch_id' => $branch->id]);
    $item = makeItem();

    $this->actingAs($sales)->postJson('/sales/phone-orders', phoneOrderPayload([
        'branch' => $branch,
        'item' => $item,
        'total_minor' => 100, // ignored: clients never set totals
    ]))->assertCreated()
        ->assertJsonPath('order.totals.total_minor', 212200);
});

test('a guest is redirected to login', function (): void {
    $this->postJson('/sales/phone-orders', phoneOrderPayload())
        ->assertUnauthorized();
});

test('kitchen staff cannot create phone orders', function (): void {
    $kitchen = makeUser('kitchen');

    $this->actingAs($kitchen)->postJson('/sales/phone-orders', phoneOrderPayload())
        ->assertForbidden();
});

test('a rider cannot create phone orders', function (): void {
    $rider = makeUser('rider');

    $this->actingAs($rider)->postJson('/sales/phone-orders', phoneOrderPayload())
        ->assertForbidden();
});

test('a phone order without lines fails validation', function (): void {
    $branch = makeOpenBranch();
    $sales = makeUser('sales', ['branch_id' => $branch->id]);

    $this->actingAs($sales)->postJson('/sales/phone-orders', phoneOrderPayload([
        'branch' => $branch,
        'lines' => [],
    ]))->assertUnprocessable();
});
