@extends('admin.layout')
@section('title', 'Tax report — PredictChain Admin')
@section('content')
@include('admin.reports._filters', ['title' => 'Tax report', 'from' => $from, 'to' => $to, 'branches' => $branches, 'branchId' => $branchId])
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="card-hard p-4"><p class="label-hard">Taxable sales</p><p class="font-display text-3xl">{{ money($tax['taxable_sales_minor']) }}</p></div>
        <div class="card-hard bg-predictchain-mustard p-4"><p class="label-hard">Tax collected</p><p class="font-display text-3xl">{{ money($tax['tax_collected_minor']) }}</p></div>
        <div class="card-hard p-4"><p class="label-hard">Orders in range</p><p class="font-display text-3xl">{{ $tax['orders'] }}</p></div>
    </div>
    <p class="mt-4">
        <a class="chip is-active" href="{{ route('admin.reports.export.pdf', ['type' => 'tax', 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'branch_id' => $branchId]) }}">Tax PDF</a>
    </p>
    <section class="card-hard mt-6 p-4">
        <h2 class="font-display text-xl uppercase">By tax rate</h2>
        <table class="mt-2 w-full text-left text-sm">
            <thead><tr class="border-b-[3px] border-predictchain-charcoal bg-predictchain-mustard"><th class="px-3 py-2">Rate</th><th class="px-3 py-2 text-right">Taxable sales</th><th class="px-3 py-2 text-right">Tax collected</th></tr></thead>
            <tbody>
                @forelse ($tax['by_rate'] as $row)
                    <tr class="border-b border-predictchain-charcoal/10"><td class="px-3 py-2 font-bold">{{ $row['rate_percent'] }}%</td><td class="px-3 py-2 text-right">{{ money($row['taxable_minor']) }}</td><td class="px-3 py-2 text-right">{{ money($row['tax_minor']) }}</td></tr>
                @empty
                    <tr><td colspan="3" class="px-3 py-6 text-center font-semibold">No taxable sales in this range.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p class="mt-3 text-xs font-semibold text-predictchain-charcoal/60">Cancelled, voided, and refunded orders are excluded. Rates come from each branch's tax % — orders carry their own tax_minor, so a mid-period rate change does not rewrite history.</p>
    </section>
@endsection
