<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\Branch;
use App\Models\Item;
use App\Models\Order;
use App\Services\ReportService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('admin.layout')]
#[Title('Dashboard — PredictChain Admin')]
final class Dashboard extends Component
{
    public ?int $branchId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('reports.view'), 403);
    }

    public function render(ReportService $reports)
    {
        $today = now(config('predictchain.timezone'))->startOfDay();
        $tomorrow = $today->copy()->addDay();
        $monthAgo = now()->subDays(30);

        $base = Order::query()
            ->whereBetween('created_at', [$today, $tomorrow])
            ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId));

        $todayOrders = (clone $base)->count();
        $todayRevenue = (int) (clone $base)->whereNotIn('status', ['cancelled', 'voided', 'refunded'])->sum('total_minor');
        $aov = $todayOrders > 0 ? (int) round($todayRevenue / max(1, (clone $base)->whereNotIn('status', ['cancelled', 'voided', 'refunded'])->count())) : 0;

        $byChannel = (clone $base)
            ->whereNotIn('status', ['cancelled', 'voided', 'refunded'])
            ->selectRaw('channel, COUNT(*) as orders, SUM(total_minor) as revenue_minor')
            ->groupBy('channel')
            ->get()
            ->map(fn ($r) => [
                'channel' => $r->channel instanceof \BackedEnum ? $r->channel->value : (string) $r->channel,
                'orders' => (int) $r->orders,
                'revenue_minor' => (int) $r->revenue_minor,
            ])->all();

        return view('livewire.admin.dashboard', [
            'todayRevenue' => $todayRevenue,
            'todayOrders' => $todayOrders,
            'aov' => $aov,
            'byChannel' => $byChannel,
            'topItems' => $reports->salesByItem($monthAgo, now(), $this->branchId, 8),
            'peakHours' => $reports->peakHours($monthAgo, now(), $this->branchId),
            'salesByDay' => $reports->salesByDay(now()->subDays(13), now(), $this->branchId),
            'lowAvailability' => Item::where('is_available', false)->orderBy('name')->limit(10)->get(),
            'liveFeed' => Order::with(['customer', 'branch', 'salesperson'])
                ->orderByDesc('created_at')->limit(15)->get(),
            'openOrders' => Order::open()->count(),
            'branches' => Branch::orderBy('name')->get(),
        ]);
    }
}
