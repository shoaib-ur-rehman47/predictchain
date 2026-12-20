<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Broadcast channel authorisation (Reverb private channels)
|--------------------------------------------------------------------------
|
| OrderStatusChanged broadcasts on private-branch.{id}.orders (kitchen /
| counter staff of that branch) and private-order.{id} (the customer who
| placed it, or staff of its branch). These tests hit the real
| POST /broadcasting/auth endpoint, not the callbacks in isolation.
|
| The app's default broadcaster is 'log' (its auth() is a no-op), so the
| tests switch to the 'reverb' driver with dummy credentials: the
| Reverb driver is Pusher-compatible and signs the auth token with a
| local HMAC — no Reverb server and no network needed.
*/

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);

    // Channel callbacks are registered on the default broadcaster at
    // boot time (routes/channels.php is required by withBroadcasting),
    // and the app boots with the 'log' driver — so re-require the file
    // now that the default is 'reverb', or the callbacks would live on
    // the log broadcaster and /broadcasting/auth would see none of
    // them (every request 403s). In production BROADCAST_CONNECTION
    // is reverb from the start, so this only matters in tests.
    require base_path('routes/channels.php');
});

/** POST /broadcasting/auth for a private channel, as a guest (no login). */
function channelAuth(string $channel): TestResponse
{
    return test()->postJson('/broadcasting/auth', [
        'channel_name' => 'private-'.$channel,
        'socket_id' => '123.456',
    ]);
}

function actingChannelAuth(User $user, string $channel): TestResponse
{
    return test()->actingAs($user)->postJson('/broadcasting/auth', [
        'channel_name' => 'private-'.$channel,
        'socket_id' => '123.456',
    ]);
}

test('branch staff can join their own branch orders channel', function (): void {
    $branch = makeBranch();
    $kitchen = makeUser('kitchen', ['branch_id' => $branch->id]);

    actingChannelAuth($kitchen, 'branch.'.$branch->id.'.orders')
        ->assertOk()
        ->assertJsonStructure(['auth']);
});

test('counter staff can join their own branch orders channel', function (): void {
    $branch = makeBranch();
    $sales = makeUser('sales', ['branch_id' => $branch->id]);

    actingChannelAuth($sales, 'branch.'.$branch->id.'.orders')->assertOk();
});

test('staff from another branch cannot join the branch orders channel', function (): void {
    $branch = makeBranch();
    $otherBranch = makeBranch();
    $kitchen = makeUser('kitchen', ['branch_id' => $otherBranch->id]);

    actingChannelAuth($kitchen, 'branch.'.$branch->id.'.orders')->assertForbidden();
});

test('admin can join any branch orders channel', function (): void {
    $branch = makeBranch();
    $admin = makeUser('admin', ['branch_id' => null]);

    actingChannelAuth($admin, 'branch.'.$branch->id.'.orders')->assertOk();
});

test('a customer cannot join a branch orders channel', function (): void {
    $branch = makeBranch();
    $customer = makeUser('customer');

    actingChannelAuth($customer, 'branch.'.$branch->id.'.orders')->assertForbidden();
});

test('a guest cannot join a branch orders channel', function (): void {
    $branch = makeBranch();

    channelAuth('branch.'.$branch->id.'.orders')->assertForbidden();
});

test('the order owner can join their order channel', function (): void {
    $owner = makeUser('customer');
    $customer = Customer::create([
        'user_id' => $owner->id,
        'name' => 'Owner Customer',
        'phone' => '03001234567',
    ]);
    $order = makeOrder(['customer_id' => $customer->id]);

    actingChannelAuth($owner, 'order.'.$order->id)
        ->assertOk()
        ->assertJsonStructure(['auth']);
});

test('branch staff can join an order channel for their branch', function (): void {
    $order = makeOrder();
    $kitchen = makeUser('kitchen', ['branch_id' => $order->branch_id]);

    actingChannelAuth($kitchen, 'order.'.$order->id)->assertOk();
});

test('a stranger cannot join someone elses order channel', function (): void {
    $order = makeOrder();
    $stranger = makeUser('customer');

    actingChannelAuth($stranger, 'order.'.$order->id)->assertForbidden();
});

test('staff from another branch cannot join an order channel', function (): void {
    $order = makeOrder();
    $otherBranch = makeBranch();
    $kitchen = makeUser('kitchen', ['branch_id' => $otherBranch->id]);

    actingChannelAuth($kitchen, 'order.'.$order->id)->assertForbidden();
});

test('joining a channel for a missing order is forbidden', function (): void {
    $kitchen = makeUser('kitchen', ['branch_id' => makeBranch()->id]);

    actingChannelAuth($kitchen, 'order.999999')->assertForbidden();
});
