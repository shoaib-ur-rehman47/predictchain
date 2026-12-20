<?php

declare(strict_types=1);

use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\MenuManager;
use App\Livewire\Admin\OrderManager;
use App\Models\ActivityLog;
use App\Models\Item;
use App\Services\ReportService;
use Livewire\Livewire;

it('blocks non-admins from every admin route', function (): void {
    $sales = makeUser('sales');

    $this->actingAs($sales)->get('/admin')->assertForbidden();
    $this->actingAs($sales)->get('/admin/menu')->assertForbidden();
    $this->actingAs($sales)->get('/admin/orders')->assertForbidden();
    $this->actingAs($sales)->get('/admin/reports')->assertForbidden();
    $this->actingAs($sales)->get('/admin/settings')->assertForbidden();
});

it('lets an admin open the dashboard and reports', function (): void {
    $admin = makeUser('admin');

    $this->actingAs($admin)->get('/admin')->assertOk();
    $this->actingAs($admin)->get('/admin/reports')->assertOk();
    $this->actingAs($admin)->get('/admin/reports/sales')->assertOk();
    $this->actingAs($admin)->get('/admin/reports/tax')->assertOk();
    $this->actingAs($admin)->get('/admin/reports/shifts')->assertOk();
});

it('reports sales by day, channel and item from server-side totals', function (): void {
    $branch = makeBranch();
    $item = makeItem();
    $order = makeOrder(['branch_id' => $branch->id, 'status' => 'delivered', 'total_minor' => 212200, 'subtotal_minor' => 170000, 'tax_minor' => 27200]);
    addOrderItem($order, $item, 2);
    makeOrder(['branch_id' => $branch->id, 'status' => 'cancelled', 'total_minor' => 999999]);

    $service = app(ReportService::class);
    $from = now()->subDay();
    $to = now()->addDay();

    $byDay = $service->salesByDay($from, $to, $branch->id);
    expect($byDay)->toHaveCount(1)
        ->and($byDay[0]['revenue_minor'])->toBe(212200)
        ->and($byDay[0]['orders'])->toBe(1);

    $byChannel = $service->salesByChannel($from, $to, $branch->id);
    expect($byChannel)->toHaveCount(1)->and($byChannel[0]['channel'])->toBe('online');

    $byItem = $service->salesByItem($from, $to, $branch->id);
    expect($byItem)->toHaveCount(1)->and($byItem[0]['quantity'])->toBe(2);

    $tax = $service->taxReport($from, $to, $branch->id);
    expect($tax['tax_collected_minor'])->toBe(27200)->and($tax['orders'])->toBe(1);
});

it('lets an admin create and toggle a menu item, and hides nothing from admin', function (): void {
    $admin = makeUser('admin');
    $category = makeCategory();

    Livewire::actingAs($admin)->test(MenuManager::class)
        ->set('itemForm.category_id', $category->id)
        ->set('itemForm.name', 'Test Smash Burger')
        ->set('itemForm.base_price', '950')
        ->set('itemForm.cost_price', '480')
        ->call('saveItem')
        ->assertHasNoErrors();

    $item = Item::where('name', 'Test Smash Burger')->firstOrFail();
    expect($item->base_price_minor)->toBe(95000)->and($item->cost_price_minor)->toBe(48000);

    Livewire::actingAs($admin)->test(MenuManager::class)
        ->call('toggleAvailability', $item->id);

    expect($item->fresh()->is_available)->toBeFalse();
});

it('rejects an illegal order status transition and accepts a legal one', function (): void {
    $admin = makeUser('admin');
    $order = makeOrder(['status' => 'delivered']);

    Livewire::actingAs($admin)->test(OrderManager::class)
        ->call('selectOrder', $order->id)
        ->set('newStatus', 'preparing')
        ->call('changeStatus')
        ->assertSet('error', 'Cannot move an order from delivered to preparing.');

    expect($order->fresh()->status->value)->toBe('delivered');

    $received = makeOrder(['status' => 'received']);
    Livewire::actingAs($admin)->test(OrderManager::class)
        ->call('selectOrder', $received->id)
        ->set('newStatus', 'accepted')
        ->call('changeStatus')
        ->assertHasNoErrors();

    expect($received->fresh()->status->value)->toBe('accepted');
    expect($received->fresh()->statusHistory()->count())->toBeGreaterThanOrEqual(1);
});

it('audit-logs a price change with old and new values', function (): void {
    $admin = makeUser('admin');
    $this->actingAs($admin);
    $item = makeItem(['base_price_minor' => 85000]);

    $item->update(['base_price_minor' => 90000]);

    $log = ActivityLog::where('action', 'items.base_price_minor.changed')->firstOrFail();
    expect($log->changes['old'])->toBe(85000)->and($log->changes['new'])->toBe(90000);
});

it('shows the dashboard with today revenue and the live feed', function (): void {
    $admin = makeUser('admin');
    $branch = makeBranch();
    makeOrder(['branch_id' => $branch->id, 'status' => 'received', 'total_minor' => 100000]);

    Livewire::actingAs($admin)->test(Dashboard::class)
        ->assertSee('Today on the pass')
        ->assertSee('Rs 1,000.00');
});
