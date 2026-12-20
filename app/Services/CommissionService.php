<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;

/**
 * Salesperson commission. Rate: the user's own commission_rate when set,
 * otherwise config/sales.php `commission_rate` (percent of completed
 * order totals). Commission is only visible to the salesperson themself
 * and to admins — the service enforces that, so no controller or Blade
 * view can leak another salesperson's figures.
 *
 * Completed = paid, closed or delivered orders in the period.
 */
final class CommissionService
{
    /** @var list<OrderStatus> */
    private const COMPLETED = [OrderStatus::Paid, OrderStatus::Closed, OrderStatus::Delivered];

    public function rateFor(User $salesperson): float
    {
        return (float) ($salesperson->commission_rate > 0
            ? $salesperson->commission_rate
            : config('sales.commission_rate', 2.0));
    }

    private function assertVisible(User $salesperson, User $viewer): void
    {
        if ($viewer->id !== $salesperson->id && $viewer->role !== 'admin' && ! $viewer->hasRole('admin')) {
            throw new AuthorizationException('You can only see your own commission.');
        }
    }

    /** Commission in minor units for one salesperson over a period. */
    public function commissionFor(User $salesperson, Carbon $from, Carbon $to, User $viewer): int
    {
        $this->assertVisible($salesperson, $viewer);
        $sales = $this->completedSalesMinor($salesperson, $from, $to);

        return (int) round($sales * $this->rateFor($salesperson) / 100);
    }

    public function completedSalesMinor(User $salesperson, Carbon $from, Carbon $to): int
    {
        return (int) Order::query()
            ->where('salesperson_id', $salesperson->id)
            ->whereIn('status', self::COMPLETED)
            ->whereBetween('created_at', [$from, $to])
            ->sum('total_minor');
    }

    public function completedOrdersCount(User $salesperson, Carbon $from, Carbon $to): int
    {
        return (int) Order::query()
            ->where('salesperson_id', $salesperson->id)
            ->whereIn('status', self::COMPLETED)
            ->whereBetween('created_at', [$from, $to])
            ->count();
    }

    /** @return array{rate:float, orders_count:int, sales_minor:int, commission_minor:int, target_minor:int, target_progress_percent:float} */
    public function todaySummary(User $salesperson, User $viewer): array
    {
        $this->assertVisible($salesperson, $viewer);
        $from = today(config('predictchain.timezone'))->startOfDay();
        $to = today(config('predictchain.timezone'))->endOfDay();
        $sales = $this->completedSalesMinor($salesperson, $from, $to);
        $target = (int) config('sales.monthly_target_minor', 0);
        $monthSales = $target > 0 ? $this->completedSalesMinor($salesperson, now()->startOfMonth(), now()->endOfMonth()) : 0;

        return [
            'rate' => $this->rateFor($salesperson),
            'orders_count' => $this->completedOrdersCount($salesperson, $from, $to),
            'sales_minor' => $sales,
            'commission_minor' => (int) round($sales * $this->rateFor($salesperson) / 100),
            'target_minor' => $target,
            'target_progress_percent' => $target > 0 ? round($monthSales / $target * 100, 1) : 0.0,
        ];
    }
}
