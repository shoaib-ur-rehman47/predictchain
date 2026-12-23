<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| PredictChain test bootstrap (Slice 5)
|--------------------------------------------------------------------------
|
| Shared helpers for every Feature/Unit test. All money is integer minor
| units (PKR paisa) and every column name below is copied from the real
| migrations in database/migrations/ (Slice 1).
|
| ROUTE CONTRACT — verified against routes/*.php (Slices 2-3). The cart
| lives in session key 'predictchain.cart.v1' (CartService::SESSION_KEY);
| seed it in HTTP tests with withSession() + CartService::lineKey().
|
|   Public/online : GET  /  GET /menu  GET /menu/{item:slug}  GET /track
|                   GET  /checkout  POST /checkout (throttle:10,1, 302 redirect)
|                   GET  /order/{order:order_number} (confirmation; needs
|                        session predictchain.last_order_id)
|                   GET  /api/menu  GET /api/orders/{order_number}?phone=...
|                   POST /contact (throttle:5,1)
|   POS / sales   : GET  /pos  POST /pos/orders {lines:[{item_id,qty,...}],
|                        payment_method, payment_amount_minor} -> 201 {order}
|                   POST /pos/orders/{order}/hold|resume
|                   POST /pos/orders/{target}/merge {from_order_id}
|                   POST /pos/orders/{order}/split {order_item_ids}
|                   POST /pos/orders/{order}/void {reason, manager_pin}
|                   POST /pos/orders/{order}/discount {percent, manager_pin?}
|                   GET  /pos/orders/{order}/receipt (?format=pdf)
|                   GET  /table/{qr_token}  POST /table/{qr_token}/orders
|                        {customer_name, lines:[{item_id,qty}]} -> 201
|                   GET  /sales  GET /sales/menu  GET /sales/orders/{order}
|                   POST /sales/shifts {opening_cash_minor} -> 302
|                   POST /sales/shifts/{shift}/close {counted_cash_minor, close_note?}
|                   Phone orders: Livewire Sales\PhoneOrderEntry (no HTTP route)
|   Kitchen       : GET  /kitchen  POST /kitchen/orders/{order}/bump
|                   (sent_to_kitchen -> preparing -> ready -> served)
|   Admin         : GET  /admin[/menu|/orders|/customers|/staff|/branches|
|                        /promotions|/settings|/content|/image-studio]
|                   (Livewire; role:admin + permission middleware)
|                   GET  /admin/reports[/sales|/tax|/shifts|...]
|   Webhooks      : POST /webhooks/payments/{stripe|jazzcash|easypaisa}
|                   (invalid signature -> 401; duplicate -> 200 ack)
|
| All routes in the contract above have landed, including
| POST /promo/validate, POST /orders/{order}/cancel, the HTTP
| phone-orders endpoint (POST /sales/phone-orders) and rider
| deliveries (GET /deliveries).
|
| REAL SERVICE CONTRACTS (used by Tier A tests):
|   App\Services\PricingService::totals(), ::lineUnitPrice(), ::lineTotal()
|   App\Services\OrderStateMachine (static allowedTransitions/canTransition,
|       instance transition(); Order::isCancellable())
|   App\Contracts\PaymentGateway::charge(Order, Payment, array): PaymentResult
|       + verifyWebhook(Request): bool + parseWebhook(Request): array
|   App\Services\CartService (session key predictchain.cart.v1)
|   App\Services\OrderService::createOnlineOrder() / cancelOnlineOrder()
|   App\Services\PosService::createOrder() / recordPayment() /
|       applyDiscount() / voidOrder() / splitBill() / mergeTabs()
|   App\Services\ShiftService::openShift() / closeShift() / verifyManagerPin()
|   App\Services\Images\ImageStudioService::generateForItem() / approve() /
|       reject() / revertToPrevious() / history()
*/

use App\Models\Branch;
use App\Models\Category;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Promotion;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class)->beforeEach(function (): void {
    // Roles + permissions mirror database/seeders/UserSeeder.php exactly.
    $permissions = [
        'menu.manage', 'orders.manage', 'orders.view.own', 'pos.use', 'kitchen.view',
        'customers.view', 'staff.manage', 'reports.view', 'settings.manage',
        'promotions.manage', 'refunds.process', 'discounts.approve',
    ];
    foreach ($permissions as $name) {
        Permission::firstOrCreate(['name' => $name]);
    }

    foreach ([
        'admin' => $permissions,
        'sales' => ['orders.view.own', 'pos.use', 'customers.view'],
        'kitchen' => ['kitchen.view'],
        'rider' => ['orders.view.own'],
        'customer' => [],
    ] as $role => $perms) {
        Role::firstOrCreate(['name' => $role])->syncPermissions($perms);
    }
})->in('Feature', 'Unit');

/** Main branch (slug matches BranchSeeder). Tax 16%, no service charge. */
function makeBranch(array $overrides = []): Branch
{
    return Branch::create(array_merge([
        'name' => 'PredictChain Gulshan',
        // Random suffix like makeCategory/makeItem: the slug column is
        // unique, and tests routinely create several branches (one per
        // makeOrder) in a single test — a fixed default would collide.
        'slug' => 'gulshan-main-'.Str::random(6),
        'phone' => '03001234567',
        'address' => 'Main University Road, Gulshan-e-Iqbal',
        'city' => 'Karachi',
        'is_active' => true,
        'accepts_delivery' => true,
        'accepts_pickup' => true,
        'accepts_dine_in' => true,
        'tax_percent' => 16,
        'service_charge_percent' => 0,
    ], $overrides));
}

function makeCategory(array $overrides = []): Category
{
    return Category::create(array_merge([
        'name' => 'Burgers',
        'slug' => 'burgers-'.Str::random(6),
        'description' => 'Smashed, stacked, sauced.',
        'sort_order' => 1,
        'is_active' => true,
    ], $overrides));
}

/** Default item: Rs 850.00 (85000 paisa), cost Rs 420.00. */
function makeItem(array $overrides = []): Item
{
    $category = $overrides['category_id'] ?? null;
    unset($overrides['category_id']);

    return Item::create(array_merge([
        'category_id' => $category ?? makeCategory()->id,
        'branch_id' => null, // null = available at all branches
        'name' => 'Zinger Blast Burger',
        'slug' => 'zinger-blast-burger-'.Str::random(6),
        'description' => 'Crispy fried chicken, cheese, house sauce.',
        'base_price_minor' => 85000,
        'cost_price_minor' => 42000,
        'is_available' => true,
        'is_featured' => false,
        'is_spicy' => true,
        'is_vegetarian' => false,
        'prep_time_minutes' => 15,
        'sort_order' => 1,
        'allergens' => ['gluten', 'dairy'],
        'nutrition' => ['calories' => 640, 'protein_g' => 32],
    ], $overrides));
}

function makeUser(string $role, array $overrides = []): User
{
    $user = User::create(array_merge([
        'name' => ucfirst($role).' User',
        'email' => $role.'-'.Str::random(6).'@predictchain.pk',
        'password' => Hash::make('password'),
        'phone' => '0300'.random_int(1000000, 9999999),
        'role' => $role,
        'branch_id' => $overrides['branch_id'] ?? null,
        'pin_hash' => Hash::make('1234'), // manager/POS PIN, matches UserSeeder
        'is_active' => true,
        'commission_rate' => $role === 'sales' ? 2.00 : 0,
    ], $overrides));

    $user->assignRole($role);

    return $user;
}

function makeTable(Branch $branch, array $overrides = []): Table
{
    return Table::create(array_merge([
        'branch_id' => $branch->id,
        'number' => 'T-'.str_pad((string) random_int(1, 99), 2, '0', STR_PAD_LEFT),
        'seats' => 4,
        'qr_token' => Str::random(48),
        'is_active' => true,
    ], $overrides));
}

function makePromotion(array $overrides = []): Promotion
{
    return Promotion::create(array_merge([
        'code' => 'TEST'.Str::upper(Str::random(5)),
        'name' => 'Test promotion',
        'type' => 'percent',
        'value_minor' => 10, // percent value: 10 = 10%
        'max_discount_minor' => 30000,
        'minimum_order_minor' => 50000,
        'usage_limit' => null,
        'usage_count' => 0,
        'per_customer_limit' => null,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addMonth(),
        'is_active' => true,
    ], $overrides));
}

/**
 * Create an order directly (no factory dependency). Totals must be passed
 * explicitly — the tests that exercise pricing go through checkout/POS,
 * never through this helper.
 */
function makeOrder(array $overrides = []): Order
{
    $branchId = $overrides['branch_id'] ?? null;
    unset($overrides['branch_id']);
    $branchId ??= makeBranch()->id;

    return Order::create(array_merge([
        'order_number' => 'FB-TEST-'.Str::upper(Str::random(8)),
        'channel' => 'online',
        'fulfillment' => 'delivery',
        'status' => 'received',
        'branch_id' => $branchId,
        'customer_id' => null,
        'table_id' => null,
        'salesperson_id' => null,
        'rider_id' => null,
        'customer_name' => 'Test Customer',
        'customer_phone' => '03001234567',
        'delivery_address' => 'House 12, Street 4, Gulshan-e-Iqbal, Karachi',
        'token_number' => null,
        'subtotal_minor' => 170000,
        'tax_minor' => 27200,
        'service_charge_minor' => 0,
        'discount_minor' => 0,
        'delivery_fee_minor' => 15000,
        'total_minor' => 212200,
        'promo_code' => null,
        'idempotency_key' => null,
    ], $overrides));
}

function addOrderItem(Order $order, Item $item, int $quantity = 2, array $overrides = []): OrderItem
{
    return $order->items()->create(array_merge([
        'item_id' => $item->id,
        'combo_id' => null,
        'item_variant_id' => null,
        'name' => $item->name,
        'unit_price_minor' => $item->base_price_minor,
        'quantity' => $quantity,
        'line_total_minor' => $item->base_price_minor * $quantity,
        'removed_ingredients' => null,
        'special_note' => null,
    ], $overrides));
}

/** Seed a branch with opening hours covering "now" so checkout passes the open-hours check. */
function makeOpenBranch(): Branch
{
    $branch = makeBranch();

    // Every weekday, not just today: a scheduled order for "+2 hours" lands
    // tomorrow when the suite runs after 22:00, and tomorrow needs hours too.
    foreach (range(0, 6) as $day) {
        $branch->openingHours()->create([
            'day_of_week' => $day,
            'opens_at' => '00:00:00',
            'closes_at' => '23:59:59',
            'is_closed' => false,
        ]);
    }

    $branch->deliveryZones()->create([
        'name' => 'Gulshan zone',
        'radius_km' => 5,
        'polygon' => null,
        'fee_minor' => 15000,
        'minimum_order_minor' => 50000,
        'is_active' => true,
    ]);

    return $branch->fresh();
}
