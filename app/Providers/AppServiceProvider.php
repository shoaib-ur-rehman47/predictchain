<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Item;
use App\Models\Order;
use App\Models\Promotion;
use App\Models\Setting;
use App\Observers\ItemObserver;
use App\Observers\OrderObserver;
use App\Observers\PromotionObserver;
use App\Observers\SettingObserver;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Item::observe(ItemObserver::class);
        Order::observe(OrderObserver::class);
        Promotion::observe(PromotionObserver::class);
        Setting::observe(SettingObserver::class);
    }
}
