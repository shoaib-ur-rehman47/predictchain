<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Permissions feature tests — role and policy boundaries
|--------------------------------------------------------------------------
|
| Written against the REAL policies (app/Policies/*) and the roles /
| permissions seeded by database/seeders/UserSeeder.php (mirrored in
| tests/Pest.php beforeEach):
|
|   admin   : every permission; policies short-circuit with before() => true
|   sales   : orders.view.own, pos.use, customers.view
|   kitchen : kitchen.view
|   rider   : orders.view.own
|   customer: (none)
|
|   OrderPolicy::view — admin sees all; kitchen sees same-branch orders;
|       sales sees an order ONLY when salesperson_id is their own id.
|   ItemPolicy::viewCostPrice — admin only, never sales/kitchen/rider.
|       The public API (MenuItemResource) does not even read cost_price.
|   SettingPolicy / UserPolicy::viewAny — settings.manage / staff.manage.
|   ShiftPolicy::close — the shift owner or an admin.
|
| The admin HTTP routes in routes/admin.php are real (role:admin +
| permission middleware) and their Blade views exist, so admin
| happy-path rendering is asserted exactly. There is still no login
| route (no auth slice yet), so the guest test registers a minimal
| stand-in login route to give the auth middleware a redirect target.
*/

use App\Models\Item;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\ShiftService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

test('a guest is redirected to login from every staff area', function (): void {
    // No auth slice has landed yet, so the login route itself does not
    // exist; register a minimal stand-in so the auth middleware has a
    // redirect target and the middleware decision is what gets tested.
    Route::get('/login', fn () => 'login')->name('login');

    $this->get('/admin')->assertRedirect('/login');
    $this->get('/admin/menu')->assertRedirect('/login');
    $this->get('/admin/settings')->assertRedirect('/login');
    $this->get('/sales')->assertRedirect('/login');
    $this->get('/kitchen')->assertRedirect('/login');
});

test('sales, kitchen and rider users are forbidden from the admin panel', function (): void {
    foreach (['sales', 'kitchen', 'rider'] as $role) {
        $user = makeUser($role);

        $this->actingAs($user)->get('/admin')->assertForbidden();
        $this->actingAs($user)->get('/admin/menu')->assertForbidden();
        $this->actingAs($user)->get('/admin/settings')->assertForbidden();
        $this->actingAs($user)->get('/admin/staff')->assertForbidden();
        $this->actingAs($user)->get('/admin/reports')->assertForbidden();
    }
});

test('an admin can open the dashboard, menu, orders and settings pages', function (): void {
    $admin = makeUser('admin');

    $this->actingAs($admin)->get('/admin')->assertOk();
    $this->actingAs($admin)->get('/admin/menu')->assertOk();
    $this->actingAs($admin)->get('/admin/orders')->assertOk();
    $this->actingAs($admin)->get('/admin/settings')->assertOk();
    $this->actingAs($admin)->get('/admin/reports')->assertOk();
});

test('admin can do everything in the item policy, sales can do nothing there', function (): void {
    $admin = makeUser('admin');
    $sales = makeUser('sales');
    $item = makeItem();

    expect($admin->can('viewAny', Item::class))->toBeTrue()
        ->and($admin->can('create', Item::class))->toBeTrue()
        ->and($admin->can('update', $item))->toBeTrue()
        ->and($admin->can('delete', $item))->toBeTrue()
        ->and($admin->can('viewCostPrice', Item::class))->toBeTrue()
        ->and($sales->can('viewAny', Item::class))->toBeFalse()
        ->and($sales->can('create', Item::class))->toBeFalse()
        ->and($sales->can('update', $item))->toBeFalse()
        ->and($sales->can('delete', $item))->toBeFalse()
        ->and($sales->can('viewCostPrice', Item::class))->toBeFalse();
});

test('cost price is visible to admin only — never to sales, kitchen or rider', function (): void {
    $item = makeItem(['cost_price_minor' => 42000]);

    foreach (['admin' => true, 'sales' => false, 'kitchen' => false, 'rider' => false] as $role => $allowed) {
        $user = makeUser($role);

        expect(Gate::forUser($user)->allows('viewCostPrice', Item::class))->toBe($allowed);
        expect($user->can('viewCostPrice', Item::class))->toBe($allowed);
    }
});

test('the sales menu page shows selling prices and never a cost price', function (): void {
    $branch = makeOpenBranch();
    $sales = makeUser('sales', ['branch_id' => $branch->id]);
    makeItem(['branch_id' => $branch->id, 'cost_price_minor' => 42000]);

    $this->actingAs($sales)->get('/sales/menu')
        ->assertOk()
        ->assertSee('Zinger Blast Burger')
        ->assertSee('Selling prices only')
        ->assertDontSee('42000');
});

test('a salesperson sees only their own orders, never another salesperson’s', function (): void {
    $branch = makeOpenBranch();
    $sara = makeUser('sales', ['branch_id' => $branch->id, 'email' => 'sara@predictchain.pk']);
    $bilal = makeUser('sales', ['branch_id' => $branch->id, 'email' => 'bilal@predictchain.pk']);
    $admin = makeUser('admin', ['branch_id' => $branch->id]);

    $mine = makeOrder(['channel' => 'counter', 'branch_id' => $branch->id, 'salesperson_id' => $sara->id]);
    $theirs = makeOrder(['channel' => 'counter', 'branch_id' => $branch->id, 'salesperson_id' => $bilal->id]);

    expect(Gate::forUser($sara)->allows('view', $mine))->toBeTrue()
        ->and(Gate::forUser($sara)->allows('view', $theirs))->toBeFalse()
        ->and(Gate::forUser($bilal)->allows('view', $mine))->toBeFalse()
        ->and(Gate::forUser($bilal)->allows('view', $theirs))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $mine))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $theirs))->toBeTrue();

    // Same boundary through the HTTP route.
    $this->actingAs($sara)->get('/sales/orders/'.$mine->id)->assertOk();
    $this->actingAs($sara)->get('/sales/orders/'.$theirs->id)->assertForbidden();
});

test('a salesperson can view the shared incoming online queue at their branch', function (): void {
    $branch = makeOpenBranch();
    $sales = makeUser('sales', ['branch_id' => $branch->id]);
    $unassigned = makeOrder(['channel' => 'online', 'branch_id' => $branch->id, 'status' => 'received', 'salesperson_id' => null]);
    $otherBranch = makeOrder([
        'channel' => 'online', 'branch_id' => makeBranch(['slug' => 'dha-branch', 'name' => 'PredictChain DHA'])->id,
        'status' => 'received', 'salesperson_id' => null,
    ]);

    expect(Gate::forUser($sales)->allows('viewIncomingQueue', $unassigned))->toBeTrue()
        ->and(Gate::forUser($sales)->allows('viewIncomingQueue', $otherBranch))->toBeFalse();
});

test('sales cannot update, refund or void orders — only admin (orders.manage) can', function (): void {
    $sales = makeUser('sales');
    $admin = makeUser('admin');
    $order = makeOrder(['channel' => 'counter', 'salesperson_id' => $sales->id]);

    expect(Gate::forUser($sales)->allows('update', $order))->toBeFalse()
        ->and(Gate::forUser($sales)->allows('refund', $order))->toBeFalse()
        ->and(Gate::forUser($sales)->allows('void', $order))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('update', $order))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('refund', $order))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('void', $order))->toBeTrue();
});

test('kitchen staff can view same-branch orders but never cost prices or other branches', function (): void {
    $branch = makeOpenBranch();
    $kitchen = makeUser('kitchen', ['branch_id' => $branch->id]);
    $sameBranch = makeOrder(['channel' => 'online', 'branch_id' => $branch->id, 'status' => 'preparing']);
    $otherBranch = makeOrder([
        'channel' => 'online', 'branch_id' => makeBranch(['slug' => 'dha-branch', 'name' => 'PredictChain DHA'])->id,
        'status' => 'preparing',
    ]);

    expect($kitchen->can('kitchen.view'))->toBeTrue()
        ->and(Gate::forUser($kitchen)->allows('view', $sameBranch))->toBeTrue()
        ->and(Gate::forUser($kitchen)->allows('view', $otherBranch))->toBeFalse()
        ->and($kitchen->can('menu.manage'))->toBeFalse()
        ->and($kitchen->can('orders.manage'))->toBeFalse()
        ->and($kitchen->can('settings.manage'))->toBeFalse()
        ->and($kitchen->can('viewCostPrice', Item::class))->toBeFalse();
});

test('riders see only their own assigned deliveries', function (): void {
    $rider = makeUser('rider');
    $otherRider = makeUser('rider');

    $mine = makeOrder(['channel' => 'online', 'status' => 'out_for_delivery', 'rider_id' => $rider->id]);
    $theirs = makeOrder(['channel' => 'online', 'status' => 'out_for_delivery', 'rider_id' => $otherRider->id]);
    $unassigned = makeOrder(['channel' => 'online', 'status' => 'ready', 'rider_id' => null]);

    // Rider scoping landed: OrderPolicy::view ties "own" for riders to
    // rider_id, not salesperson_id. A rider sees their assigned
    // delivery only — never another rider's, never an unassigned order.
    expect($rider->can('orders.view.own'))->toBeTrue()
        ->and(Gate::forUser($rider)->allows('view', $mine))->toBeTrue()
        ->and(Gate::forUser($rider)->allows('view', $theirs))->toBeFalse()
        ->and(Gate::forUser($rider)->allows('view', $unassigned))->toBeFalse()
        ->and(Gate::forUser($rider)->allows('viewCostPrice', Item::class))->toBeFalse();
});

test('staff management and settings are admin-only', function (): void {
    $admin = makeUser('admin');
    $sales = makeUser('sales');
    $target = makeUser('sales');

    expect(Gate::forUser($admin)->allows('viewAny', User::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('create', User::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('delete', $target))->toBeTrue()
        ->and(Gate::forUser($sales)->allows('viewAny', User::class))->toBeFalse()
        ->and(Gate::forUser($sales)->allows('create', User::class))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('viewAny', Setting::class))->toBeTrue()
        ->and(Gate::forUser($sales)->allows('viewAny', Setting::class))->toBeFalse();
});

test('an admin cannot delete their own account', function (): void {
    $admin = makeUser('admin');

    expect(Gate::forUser($admin)->allows('delete', $admin))->toBeFalse();
});

test('a salesperson can view their own profile but not another staff member’s', function (): void {
    $sara = makeUser('sales', ['email' => 'sara@predictchain.pk']);
    $bilal = makeUser('sales', ['email' => 'bilal@predictchain.pk']);

    expect(Gate::forUser($sara)->allows('view', $sara))->toBeTrue()
        ->and(Gate::forUser($sara)->allows('view', $bilal))->toBeFalse();
});

test('only the shift owner or an admin can close a shift', function (): void {
    $branch = makeOpenBranch();
    $sara = makeUser('sales', ['branch_id' => $branch->id, 'email' => 'sara@predictchain.pk']);
    $bilal = makeUser('sales', ['branch_id' => $branch->id, 'email' => 'bilal@predictchain.pk']);
    $admin = makeUser('admin', ['branch_id' => $branch->id]);

    $shift = app(ShiftService::class)->openShift($sara, $branch, 100000);

    expect(Gate::forUser($sara)->allows('close', $shift))->toBeTrue()
        ->and(Gate::forUser($bilal)->allows('close', $shift))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('close', $shift))->toBeTrue();

    // And through the route: another salesperson is forbidden.
    $this->actingAs($bilal)->post('/sales/shifts/'.$shift->id.'/close', [
        'counted_cash_minor' => 100000,
    ])->assertForbidden();
});
