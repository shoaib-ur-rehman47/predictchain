<?php

declare(strict_types=1);

use App\Http\Controllers\OnlineOrderController;
use Illuminate\Support\Facades\Route;

/*
| Online ordering (Slice 2, channel = 'online'). Kept apart from the
| on-site POS routes (/pos, /table) on purpose: different rules, different
| validation, different state flow. Checkout and promo attempts are
| throttled; the idempotency key in CheckoutRequest stops double orders.
*/

Route::get('/checkout', [OnlineOrderController::class, 'checkout'])->name('online.checkout');
Route::post('/checkout', [OnlineOrderController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('online.checkout.store');
Route::get('/order/{order:order_number}', [OnlineOrderController::class, 'confirmation'])
    ->name('online.confirmation');
Route::post('/orders/{order}/cancel', [OnlineOrderController::class, 'cancel'])
    ->middleware('throttle:10,1')
    ->name('orders.cancel');
Route::post('/promo/validate', [OnlineOrderController::class, 'validatePromo'])
    ->middleware('throttle:10,1')
    ->name('promo.validate');
