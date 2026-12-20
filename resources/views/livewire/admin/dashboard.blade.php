<div>
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-4xl uppercase leading-none">Today on the pass</h1>
            <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">{{ now(config('predictchain.timezone'))->format('l, j F Y') }} · {{ $openOrders }} open orders right now</p>
        </div>
        <label class="flex items-center gap-2 text-xs font-extrabold uppercase tracking-wide">
            Branch
            <select wire:model.live="branchId" class="input-hard !w-auto !min-h-10">
                <option value="">All branches</option>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                @endforeach
            </select>
        </label>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card-hard p-4">
            <p class="label-hard">Today's revenue</p>
            <p class="font-display text-3xl">{{ money($todayRevenue) }}</p>
            <p class="text-xs font-semibold text-predictchain-charcoal/60">{{ $todayOrders }} orders so far</p>
        </div>
        <div class="card-hard p-4">
            <p class="label-hard">Orders today</p>
            <p class="font-display text-3xl">{{ $todayOrders }}</p>
            <p class="text-xs font-semibold text-predictchain-charcoal/60">All channels, excluding cancelled / voided / refunded</p>
        </div>
        <div class="card-hard p-4">
            <p class="label-hard">Average order value</p>
            <p class="font-display text-3xl">{{ money($aov) }}</p>
            <p class="text-xs font-semibold text-predictchain-charcoal/60">Revenue ÷ paid orders</p>
        </div>
        <div class="card-hard bg-predictchain-mustard p-4">
            <p class="label-hard">Orders by channel</p>
            @forelse ($byChannel as $row)
                <p class="flex justify-between text-sm font-bold"><span class="uppercase">{{ str_replace('_', ' ', $row['channel']) }}</span><span>{{ $row['orders'] }} · {{ money($row['revenue_minor']) }}</span></p>
            @empty
                <p class="text-sm font-semibold">No orders yet today.</p>
            @endforelse
        </div>
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
        <section class="card-hard p-4" aria-labelledby="sales-chart-title">
            <h2 id="sales-chart-title" class="font-display text-xl uppercase">Last 14 days — revenue</h2>
            <p class="text-xs font-semibold text-predictchain-charcoal/60">Daily revenue, all channels.</p>
            <div class="mt-3 h-64"><canvas id="salesChart" role="img" aria-label="Bar chart of daily revenue for the last 14 days"></canvas></div>
        </section>
        <section class="card-hard p-4" aria-labelledby="peak-chart-title">
            <h2 id="peak-chart-title" class="font-display text-xl uppercase">Peak hours — last 30 days</h2>
            <p class="text-xs font-semibold text-predictchain-charcoal/60">When the kitchen is busiest. Staff the rush, not the lull.</p>
            <div class="mt-3 h-64"><canvas id="peakChart" role="img" aria-label="Bar chart of orders per hour of day"></canvas></div>
        </section>
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-3">
        <section class="card-hard p-4" aria-labelledby="top-items-title">
            <h2 id="top-items-title" class="font-display text-xl uppercase">Top items — 30 days</h2>
            @forelse ($topItems as $i => $row)
                <p class="flex justify-between gap-2 border-b border-predictchain-charcoal/10 py-2 text-sm">
                    <span class="font-bold">{{ $i + 1 }}. {{ $row['item'] }}</span>
                    <span class="shrink-0">{{ $row['quantity'] }} sold · {{ money($row['revenue_minor']) }}</span>
                </p>
            @empty
                <p class="py-3 text-sm font-semibold">No sales in the last 30 days.</p>
            @endforelse
        </section>

        <section class="card-hard p-4" aria-labelledby="low-stock-title">
            <h2 id="low-stock-title" class="font-display text-xl uppercase">Off the menu</h2>
            @forelse ($lowAvailability as $item)
                <p class="flex items-center justify-between gap-2 border-b border-predictchain-charcoal/10 py-2 text-sm">
                    <span class="font-bold">{{ $item->name }}</span>
                    <a href="{{ route('admin.menu') }}" class="chip">Fix in Menu</a>
                </p>
            @empty
                <p class="py-3 text-sm font-semibold">Everything is available. Nothing to fix.</p>
            @endforelse
        </section>

        <section class="card-hard p-4" aria-labelledby="live-feed-title">
            <h2 id="live-feed-title" class="font-display text-xl uppercase">Live order feed</h2>
            @forelse ($liveFeed as $order)
                <a href="{{ route('admin.orders') }}" class="flex justify-between gap-2 border-b border-predictchain-charcoal/10 py-2 text-sm hover:bg-predictchain-mustard/40">
                    <span class="font-bold">#{{ $order->order_number }} · {{ $order->customer?->name ?? $order->customer_name ?? 'Guest' }}</span>
                    <span class="shrink-0"><span class="chip !min-h-7 !py-0">{{ str_replace('_', ' ', $order->status->value) }}</span> {{ money($order->total_minor) }}</span>
                </a>
            @empty
                <p class="py-3 text-sm font-semibold">No orders yet.</p>
            @endforelse
        </section>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const salesData = @json($salesByDay);
    const peakData = @json($peakHours);
    const money = v => 'Rs ' + (v / 100).toLocaleString('en-PK', {minimumFractionDigits: 2});

    const salesCtx = document.getElementById('salesChart');
    if (salesCtx && window.Chart) {
        new Chart(salesCtx, {
            type: 'bar',
            data: {
                labels: salesData.map(r => r.date.slice(5)),
                datasets: [{ label: 'Revenue', data: salesData.map(r => r.revenue_minor / 100), backgroundColor: '#e08a2e', borderColor: '#0b0908', borderWidth: 2 }],
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false }, tooltip: { backgroundColor: '#1e1815', borderColor: '#c9a35c', borderWidth: 1, titleColor: '#f3e9d7', bodyColor: '#f3e9d7', callbacks: { label: c => money(c.parsed.y * 100) } } },
                scales: { x: { ticks: { color: '#a89a86' }, grid: { color: 'rgba(201,163,92,0.15)' } }, y: { ticks: { color: '#a89a86', callback: v => 'Rs ' + v.toLocaleString('en-PK') }, grid: { color: 'rgba(201,163,92,0.15)' } } },
            },
        });
    }

    const peakCtx = document.getElementById('peakChart');
    if (peakCtx && window.Chart) {
        const hours = Array.from({length: 24}, (_, h) => h);
        new Chart(peakCtx, {
            type: 'bar',
            data: {
                labels: hours.map(h => String(h).padStart(2, '0') + ':00'),
                datasets: [{ label: 'Orders', data: hours.map(h => peakData.find(r => r.hour === h)?.orders ?? 0), backgroundColor: '#c9a35c', borderColor: '#0b0908', borderWidth: 2 }],
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false }, tooltip: { backgroundColor: '#1e1815', borderColor: '#c9a35c', borderWidth: 1, titleColor: '#f3e9d7', bodyColor: '#f3e9d7' } },
                scales: { x: { ticks: { color: '#a89a86' }, grid: { color: 'rgba(201,163,92,0.15)' } }, y: { ticks: { color: '#a89a86' }, grid: { color: 'rgba(201,163,92,0.15)' } } },
            },
        });
    }
});
</script>
@endpush
