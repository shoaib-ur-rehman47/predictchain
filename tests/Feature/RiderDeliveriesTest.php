<?php

declare(strict_types=1);

/*
| Rider deliveries (GET /deliveries): a rider sees only orders assigned
| to them — list and detail — never another rider's order, never an
| unassigned order, and never cost prices. The rider can mark their own
| ready / out-for-delivery order delivered through the state machine.
*/

use App\Models\Order;

function riderOrders(): array
{
    $rider = makeUser('rider');
    $otherRider = makeUser('rider');

    return [
        'rider' => $rider,
        'other' => $otherRider,
        'mine' => makeOrder(['channel' => 'online', 'status' => 'out_for_delivery', 'rider_id' => $rider->id]),
        'theirs' => makeOrder(['channel' => 'online', 'status' => 'out_for_delivery', 'rider_id' => $otherRider->id]),
        'unassigned' => makeOrder(['channel' => 'online', 'status' => 'ready', 'rider_id' => null]),
    ];
}

test('a rider list shows only their own assigned deliveries', function (): void {
    ['rider' => $rider, 'mine' => $mine, 'theirs' => $theirs, 'unassigned' => $unassigned] = riderOrders();

    $response = $this->actingAs($rider)->get('/deliveries');

    $response->assertOk()
        ->assertSee($mine->order_number)
        ->assertDontSee($theirs->order_number)
        ->assertDontSee($unassigned->order_number);
});

test('a rider can open their own assigned delivery', function (): void {
    ['rider' => $rider, 'mine' => $mine] = riderOrders();

    $this->actingAs($rider)->get('/deliveries/'.$mine->id)
        ->assertOk()
        ->assertSee($mine->order_number)
        ->assertSee($mine->delivery_address);
});

test('a rider cannot open another rider’s delivery', function (): void {
    ['rider' => $rider, 'theirs' => $theirs] = riderOrders();

    $this->actingAs($rider)->get('/deliveries/'.$theirs->id)->assertForbidden();
});

test('a rider cannot open an unassigned order', function (): void {
    ['rider' => $rider, 'unassigned' => $unassigned] = riderOrders();

    $this->actingAs($rider)->get('/deliveries/'.$unassigned->id)->assertForbidden();
});

test('a rider can mark their own delivery delivered', function (): void {
    ['rider' => $rider, 'mine' => $mine] = riderOrders();

    $this->actingAs($rider)->post('/deliveries/'.$mine->id.'/delivered')
        ->assertRedirect('/deliveries');

    expect($mine->fresh()->status->value)->toBe('delivered');
});

test('a rider cannot mark another rider’s delivery delivered', function (): void {
    ['rider' => $rider, 'theirs' => $theirs] = riderOrders();

    $this->actingAs($rider)->post('/deliveries/'.$theirs->id.'/delivered')->assertForbidden();

    expect($theirs->fresh()->status->value)->toBe('out_for_delivery');
});

test('a rider cannot mark a delivered order delivered again', function (): void {
    $rider = makeUser('rider');
    $done = makeOrder(['channel' => 'online', 'status' => 'delivered', 'rider_id' => $rider->id]);

    $this->actingAs($rider)->post('/deliveries/'.$done->id.'/delivered')
        ->assertRedirect('/deliveries/'.$done->id);

    expect($done->fresh()->status->value)->toBe('delivered');
});

test('a rider never sees cost prices on the delivery pages', function (): void {
    ['rider' => $rider, 'mine' => $mine] = riderOrders();

    $this->actingAs($rider)->get('/deliveries')
        ->assertOk()
        ->assertDontSee('cost_price_minor')
        ->assertDontSee('42000');
    $this->actingAs($rider)->get('/deliveries/'.$mine->id)
        ->assertOk()
        ->assertDontSee('cost_price_minor');
});

test('a salesperson cannot open the rider delivery pages', function (): void {
    $sales = makeUser('sales');
    ['mine' => $mine] = riderOrders();

    $this->actingAs($sales)->get('/deliveries')->assertForbidden();
    $this->actingAs($sales)->get('/deliveries/'.$mine->id)->assertForbidden();
});

test('a guest is redirected to login from the delivery pages', function (): void {
    $this->get('/deliveries')->assertRedirect('/login');
});

test('a rider lands on their deliveries after login', function (): void {
    $rider = makeUser('rider', ['email' => 'rider-landing@predictchain.pk']);

    $this->post('/login', ['email' => 'rider-landing@predictchain.pk', 'password' => 'password'])
        ->assertRedirect('/deliveries');
});
