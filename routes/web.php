<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\PublicController;
use Illuminate\Support\Facades\Route;

/*
| Public website (Slice 2). Online ordering routes live in
| routes/online.php and are loaded at the bottom of this file; admin,
| POS, sales and kitchen routes live in their own files and are wired
| in bootstrap/app.php by their slices.
*/

Route::get('/', [PublicController::class, 'home'])->name('home');
Route::get('/menu', [PublicController::class, 'menu'])->name('menu');
Route::get('/menu/{item:slug}', [PublicController::class, 'item'])->name('menu.item');
Route::get('/deals', [PublicController::class, 'deals'])->name('deals');
Route::get('/locations', [PublicController::class, 'locations'])->name('locations');
Route::get('/about', [PublicController::class, 'about'])->name('about');

Route::get('/contact', [PublicController::class, 'contact'])->name('contact');
Route::post('/contact', [PublicController::class, 'storeContact'])
    ->middleware('throttle:5,1')
    ->name('contact.store');

Route::get('/track', fn () => view('public.tracking'))->name('track');
Route::get('/terms', [PublicController::class, 'terms'])->name('terms');
Route::get('/privacy', [PublicController::class, 'privacy'])->name('privacy');
Route::get('/refund-policy', [PublicController::class, 'refund'])->name('refund');

Route::get('/sitemap.xml', [PublicController::class, 'sitemap'])->name('sitemap');

// Staff login — minimal, no starter kit (see LoginController).
Route::get('/login', [LoginController::class, 'show'])->middleware('guest')->name('login');
Route::post('/login', [LoginController::class, 'store'])->middleware(['guest', 'throttle:10,1'])->name('login.store');
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

require __DIR__.'/online.php';
