<?php

declare(strict_types=1);

use App\Http\Controllers\KitchenController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\PosOrderController;
use App\Http\Controllers\PosSyncController;
use App\Http\Controllers\TableQrController;
use App\Livewire\Pos\CounterPos;
use App\Livewire\Pos\KioskView;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| POS / on-site ordering / kitchen routes (Slice 3)
|--------------------------------------------------------------------------
| Loaded from bootstrap/app.php. URIs match the contract in tests/Pest.php.
| Staff routes need an open shift for cash sales, but the shift check
| lives in the components/services — the routes only gate role/permission.
*/

// Public: QR table ordering (no login; the 48-char token is the credential).
Route::get('/table/{qr_token}', [TableQrController::class, 'show'])->name('pos.table');
Route::post('/table/{qr_token}/orders', [TableQrController::class, 'store'])
    ->middleware('throttle:30,1')
    ->name('pos.table.store');

// Payment webhooks (signature verified in the controller; no auth).
Route::post('/webhooks/payments/{gateway}', [PaymentWebhookController::class, 'handle'])
    ->whereIn('gateway', ['stripe', 'jazzcash', 'easypaisa'])
    ->middleware('throttle:120,1')
    ->name('payments.webhook');

Route::middleware(['auth', 'permission:pos.use'])->group(function (): void {
    // Counter POS screen.
    Route::get('/pos', CounterPos::class)->name('pos.index');
    // Self-service kiosk (large touch UI, idle reset).
    Route::get('/pos/kiosk', KioskView::class)->name('pos.kiosk');

    // Offline-sync endpoint: queued orders replayed after a drop.
    Route::post('/pos/sync', [PosSyncController::class, 'store'])
        ->middleware('throttle:60,1')
        ->name('pos.sync');

    // POS order actions (also used by the offline-sync client + tests).
    Route::post('/pos/orders', [PosOrderController::class, 'store'])->name('pos.orders.store');
    Route::post('/pos/orders/{order}/hold', [PosOrderController::class, 'hold'])->name('pos.orders.hold');
    Route::post('/pos/orders/{order}/resume', [PosOrderController::class, 'resume'])->name('pos.orders.resume');
    Route::post('/pos/orders/{order}/merge', [PosOrderController::class, 'merge'])->name('pos.orders.merge');
    Route::post('/pos/orders/{order}/split', [PosOrderController::class, 'split'])->name('pos.orders.split');
    Route::post('/pos/orders/{order}/void', [PosOrderController::class, 'void'])->name('pos.orders.void');
    Route::post('/pos/orders/{order}/discount', [PosOrderController::class, 'discount'])->name('pos.orders.discount');

    // Receipts: ?format=pdf downloads the 80mm DomPDF receipt.
    Route::get('/pos/orders/{order}/receipt', [PosOrderController::class, 'receipt'])->name('pos.orders.receipt');
    Route::get('/pos/orders/{order}/kitchen-ticket', [PosOrderController::class, 'kitchenTicket'])->name('pos.orders.kitchen-ticket');
});

// Kitchen display screen + bump action.
Route::middleware(['auth', 'permission:kitchen.view|pos.use'])->group(function (): void {
    Route::get('/kitchen', [KitchenController::class, 'show'])->name('kitchen.index');
    Route::post('/kitchen/orders/{order}/bump', [KitchenController::class, 'bump'])->name('kitchen.orders.bump');
});
