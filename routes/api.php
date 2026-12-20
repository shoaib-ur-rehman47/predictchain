<?php

declare(strict_types=1);

use App\Http\Resources\MenuItemResource;
use App\Http\Resources\OrderResource;
use App\Models\Item;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok', 'app' => config('predictchain.name')]));

/*
| Public read API (Slice 2). Menu data for embeds/apps; order tracking
| by order number + phone (the phone must match — see OrderTracker).
| Both are throttled and expose no cost prices.
*/
Route::get('/menu', function () {
    $items = Item::query()->available()
        ->with(['category', 'variants', 'addonGroups.addons', 'images' => fn ($q) => $q->approved()->orderBy('angle')])
        ->orderBy('category_id')->orderBy('sort_order')
        ->paginate(50);

    return MenuItemResource::collection($items);
})->middleware('throttle:60,1')->name('api.menu');

Route::get('/orders/{order_number}', function (string $orderNumber, Request $request, OrderService $orders) {
    $order = Order::query()->where('order_number', mb_strtoupper($orderNumber))
        ->with(['items.addons', 'statusHistory', 'branch'])
        ->firstOrFail();

    abort_unless(
        $orders->normalizePhone($order->customer_phone ?? '') === $orders->normalizePhone((string) $request->query('phone')),
        404,
        'No order matches that number and phone.'
    );

    return new OrderResource($order);
})->middleware('throttle:10,1')->name('api.orders.show');
