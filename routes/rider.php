<?php

declare(strict_types=1);

use App\Http\Controllers\RiderController;
use Illuminate\Support\Facades\Route;

/*
| Rider deliveries (Slice 3 follow-up). Riders see only orders assigned
| to them — enforced by OrderPolicy::view plus the forRider scope in
| RiderController. No cost prices, no other riders' orders.
*/
Route::middleware(['auth', 'role:rider'])->prefix('deliveries')->name('deliveries.')->group(function (): void {
    Route::get('/', [RiderController::class, 'index'])->name('index');
    Route::get('/{order}', [RiderController::class, 'show'])->name('show');
    Route::post('/{order}/delivered', [RiderController::class, 'markDelivered'])->name('delivered');
});
