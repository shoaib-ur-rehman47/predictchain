@extends('admin.layout')
@section('title', 'Reports — PredictChain Admin')
@section('content')
@include('admin.reports._filters', ['title' => 'Reports', 'from' => $from, 'to' => $to, 'branches' => $branches, 'branchId' => $branchId])
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @php $total = collect($byDay)->sum('revenue_minor'); $orders = collect($byDay)->sum('orders'); @endphp
        <div class="card-hard p-4"><p class="label-hard">Revenue in range</p><p class="font-display text-3xl">{{ money($total) }}</p></div>
        <div class="card-hard p-4"><p class="label-hard">Orders in range</p><p class="font-display text-3xl">{{ $orders }}</p></div>
        <div class="card-hard p-4"><p class="label-hard">Average order value</p><p class="font-display text-3xl">{{ $orders ? money((int) round($total / $orders)) : money(0) }}</p></div>
        <div class="card-hard bg-predictchain-mustard p-4">
            <p class="label-hard">Exports</p>
            <p class="flex flex-wrap gap-2">
                <a class="chip" href="{{ route('admin.reports.export.csv', ['type' => 'by-day', 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}">Daily CSV</a>
                <a class="chip" href="{{ route('admin.reports.export.pdf', ['type' => 'sales', 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}">Sales PDF</a>
            </p>
        </div>
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
        <section class="card-hard p-4">
            <h2 class="font-display text-xl uppercase">By channel</h2>
            @forelse ($byChannel as $row)
                <p class="flex justify-between border-b border-predictchain-charcoal/10 py-2 text-sm"><span class="font-bold uppercase">{{ str_replace('_', ' ', $row['channel']) }}</span><span>{{ $row['orders'] }} orders · {{ money($row['revenue_minor']) }}</span></p>
            @empty <p class="py-3 text-sm font-semibold">No sales in this range.</p> @endforelse
        </section>
        <section class="card-hard p-4">
            <h2 class="font-display text-xl uppercase">By category</h2>
            @forelse ($byCategory as $row)
                <p class="flex justify-between border-b border-predictchain-charcoal/10 py-2 text-sm"><span class="font-bold">{{ $row['category'] }}</span><span>{{ $row['orders'] }} orders · {{ money($row['revenue_minor']) }}</span></p>
            @empty <p class="py-3 text-sm font-semibold">No sales in this range.</p> @endforelse
        </section>
    </div>

    <section class="card-hard mt-6 p-4">
        <h2 class="font-display text-xl uppercase">By branch</h2>
        @forelse ($byBranch as $row)
            <p class="flex justify-between border-b border-predictchain-charcoal/10 py-2 text-sm"><span class="font-bold">{{ $row['branch'] }}</span><span>{{ $row['orders'] }} orders · {{ money($row['revenue_minor']) }} · AOV {{ money($row['aov_minor']) }}</span></p>
        @empty <p class="py-3 text-sm font-semibold">No sales in this range.</p> @endforelse
        <p class="mt-4 flex flex-wrap gap-2">
            <a href="{{ route('admin.reports.sales', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="btn btn-primary !min-h-10">Full sales report</a>
            <a href="{{ route('admin.reports.tax', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="btn btn-ghost !min-h-10">Tax report</a>
            <a href="{{ route('admin.reports.shifts') }}" class="btn btn-ghost !min-h-10">Shift reports</a>
        </p>
    </section>
@endsection
