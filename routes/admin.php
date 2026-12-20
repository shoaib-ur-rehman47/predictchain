<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\ReportController;
use App\Livewire\Admin\BranchManager;
use App\Livewire\Admin\CustomerManager;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\ImageStudio;
use App\Livewire\Admin\MenuManager;
use App\Livewire\Admin\OrderManager;
use App\Livewire\Admin\PromotionManager;
use App\Livewire\Admin\SettingsManager;
use App\Livewire\Admin\SiteContentManager;
use App\Livewire\Admin\StaffManager;
use Illuminate\Support\Facades\Route;

/*
| Admin panel. Every route requires an authenticated admin role; individual
| Livewire components additionally authorize via policies (menu.manage,
| orders.manage, staff.manage, settings.manage, promotions.manage).
| Sales staff never reach this file — they use /sales (Slice 8).
*/
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', Dashboard::class)->name('dashboard');

    Route::get('/menu', MenuManager::class)->name('menu')->middleware('permission:menu.manage');
    Route::get('/image-studio', ImageStudio::class)->name('image-studio')->middleware('permission:menu.manage');
    Route::get('/orders', OrderManager::class)->name('orders')->middleware('permission:orders.manage');
    Route::get('/customers', CustomerManager::class)->name('customers')->middleware('permission:customers.view');
    Route::get('/staff', StaffManager::class)->name('staff')->middleware('permission:staff.manage');
    Route::get('/branches', BranchManager::class)->name('branches')->middleware('permission:settings.manage');
    Route::get('/promotions', PromotionManager::class)->name('promotions')->middleware('permission:promotions.manage');
    Route::get('/settings', SettingsManager::class)->name('settings')->middleware('permission:settings.manage');
    Route::get('/content', SiteContentManager::class)->name('content')->middleware('permission:settings.manage');

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index')->middleware('permission:reports.view');
    Route::get('/reports/sales', [ReportController::class, 'sales'])->name('reports.sales')->middleware('permission:reports.view');
    Route::get('/reports/tax', [ReportController::class, 'tax'])->name('reports.tax')->middleware('permission:reports.view');
    Route::get('/reports/shifts', [ReportController::class, 'shifts'])->name('reports.shifts')->middleware('permission:reports.view');
    Route::get('/reports/shifts/{shift}', [ReportController::class, 'shift'])->name('reports.shift')->middleware('permission:reports.view');
    Route::get('/reports/export/{type}.csv', [ReportController::class, 'exportCsv'])->name('reports.export.csv')->middleware('permission:reports.view');
    Route::get('/reports/export/{type}.pdf', [ReportController::class, 'exportPdf'])->name('reports.export.pdf')->middleware('permission:reports.view');
});
