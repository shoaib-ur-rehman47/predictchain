<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\OrderStatusChanged;
use App\Listeners\LogOrderStatusChange;
use App\Listeners\NotifyCustomerOfStatusChange;
use App\Models\Order;
use App\Models\Shift;
use App\Policies\OrderPolicy;
use App\Policies\ShiftPolicy;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

/**
 * Registered in bootstrap/app.php via ->withProviders([...]).
 * Event listeners are declared here (not discovered) so the status-change
 * side effects — audit log, customer notification — are explicit and
 * cannot silently disappear if a class is renamed.
 */
class EventServiceProvider extends ServiceProvider
{
    /** @var array<class-string, list<class-string>> */
    protected $listen = [
        OrderStatusChanged::class => [
            LogOrderStatusChange::class,
            NotifyCustomerOfStatusChange::class,
        ],
    ];

    public function boot(): void
    {
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(Shift::class, ShiftPolicy::class);
    }
}
