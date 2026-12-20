@extends('admin.layout')
@section('title', 'Sales report — PredictChain Admin')
@section('content')
@include('admin.reports._filters', ['title' => 'Sales report', 'from' => $from, 'to' => $to, 'branches' => $branches, 'branchId' => $branchId])
    @php $total = collect($byDay)->sum('revenue_minor'); $orders = collect($byDay)->sum('orders'); @endphp
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="card-hard p-4"><p class="label-hard">Revenue</p><p class="font-display text-3xl">{{ money($total) }}</p></div>
        <div class="card-hard p-4"><p class="label-hard">Orders</p><p class="font-display text-3xl">{{ $orders }}</p></div>
        <div class="card-hard p-4"><p class="label-hard">Average order value</p><p class="font-display text-3xl">{{ $orders ? money((int) round($total / $orders)) : money(0) }}</p></div>
    </div>
    <p class="mt-4 flex flex-wrap gap-2">
        @foreach (['by-day' => 'Daily CSV', 'by-item' => 'Items CSV', 'by-category' => 'Categories CSV', 'by-channel' => 'Channels CSV', 'by-salesperson' => 'Salespeople CSV', 'by-branch' => 'Branches CSV'] as $type => $label)
            <a class="chip" href="{{ route('admin.reports.export.csv', ['type' => $type, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'branch_id' => $branchId]) }}">{{ $label }}</a>
        @endforeach
        <a class="chip is-active" href="{{ route('admin.reports.export.pdf', ['type' => 'sales', 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'branch_id' => $branchId]) }}">Sales PDF</a>
    </p>

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
        <section class="card-hard p-4">
            <h2 class="font-display text-xl uppercase">Sales by day</h2>
            @forelse ($byDay as $row)
                <p class="flex justify-between border-b border-predictchain-charcoal/10 py-1.5 text-sm"><span class="font-bold">{{ $row['date'] }}</span><span>{{ $row['orders'] }} orders · {{ money($row['revenue_minor']) }}</span></p>
            @empty <p class="py-3 text-sm font-semibold">No sales in this range.</p> @endforelse
        </section>
        <section class="card-hard p-4">
            <h2 class="font-display text-xl uppercase">Top items</h2>
            @forelse ($byItem as $row)
                <p class="flex justify-between border-b border-predictchain-charcoal/10 py-1.5 text-sm"><span class="font-bold">{{ $row['item'] }}</span><span>{{ $row['quantity'] }} sold · {{ money($row['revenue_minor']) }}</span></p>
            @empty <p class="py-3 text-sm font-semibold">No item sales in this range.</p> @endforelse
        </section>
        <section class="card-hard p-4">
            <h2 class="font-display text-xl uppercase">By category</h2>
            @forelse ($byCategory as $row)
                <p class="flex justify-between border-b border-predictchain-charcoal/10 py-1.5 text-sm"><span class="font-bold">{{ $row['category'] }}</span><span>{{ $row['orders'] }} orders · {{ money($row['revenue_minor']) }}</span></p>
            @empty <p class="py-3 text-sm font-semibold">No sales in this range.</p> @endforelse
        </section>
        <section class="card-hard p-4">
            <h2 class="font-display text-xl uppercase">By channel</h2>
            @forelse ($byChannel as $row)
                <p class="flex justify-between border-b border-predictchain-charcoal/10 py-1.5 text-sm"><span class="font-bold uppercase">{{ str_replace('_', ' ', $row['channel']) }}</span><span>{{ $row['orders'] }} orders · {{ money($row['revenue_minor']) }} · AOV {{ money($row['aov_minor']) }}</span></p>
            @empty <p class="py-3 text-sm font-semibold">No sales in this range.</p> @endforelse
        </section>
        <section class="card-hard p-4">
            <h2 class="font-display text-xl uppercase">By salesperson</h2>
            @forelse ($bySalesperson as $row)
                <p class="flex justify-between border-b border-predictchain-charcoal/10 py-1.5 text-sm"><span class="font-bold">{{ $row['salesperson'] }}</span><span>{{ $row['orders'] }} orders · {{ money($row['revenue_minor']) }} · commission {{ money($row['commission_minor']) }}</span></p>
            @empty <p class="py-3 text-sm font-semibold">No salesperson orders in this range.</p> @endforelse
        </section>
        <section class="card-hard p-4">
            <h2 class="font-display text-xl uppercase">By branch</h2>
            @forelse ($byBranch as $row)
                <p class="flex justify-between border-b border-predictchain-charcoal/10 py-1.5 text-sm"><span class="font-bold">{{ $row['branch'] }}</span><span>{{ $row['orders'] }} orders · {{ money($row['revenue_minor']) }} · AOV {{ money($row['aov_minor']) }}</span></p>
            @empty <p class="py-3 text-sm font-semibold">No sales in this range.</p> @endforelse
        </section>
    </div>
@endsection
