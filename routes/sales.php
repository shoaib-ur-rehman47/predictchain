<?php

declare(strict_types=1);

use App\Http\Controllers\PhoneOrderController;
use App\Http\Controllers\SalesController;
use App\Livewire\Sales\SalesDashboard;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Salesperson panel routes (Slice 3)
|--------------------------------------------------------------------------
| A focused, fast interface for staff who sell — not a reduced admin
| panel. Salespersons never see cost prices, staff management, system
| settings or other salespersons' figures (OrderPolicy / ShiftPolicy /
| CommissionService enforce this; the routes only gate the role).
*/
Route::middleware(['auth', 'permission:pos.use'])->prefix('sales')->name('sales.')->group(function (): void {
    Route::get('/', SalesDashboard::class)->name('dashboard');
    Route::get('/menu', [SalesController::class, 'menu'])->name('menu');
    Route::get('/orders/{order}', [SalesController::class, 'showOrder'])->name('orders.show');

    // Phone orders over HTTP: same service + validation as the
    // PhoneOrderEntry Livewire screen, channel = "phone".
    Route::post('/phone-orders', [PhoneOrderController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('phone-orders.store');

    // Shifts: open at the start of the day, close with counted cash.
    Route::post('/shifts', [SalesController::class, 'storeShift'])->name('shifts.store');
    Route::post('/shifts/{shift}/close', [SalesController::class, 'closeShift'])->name('shifts.close');
});
