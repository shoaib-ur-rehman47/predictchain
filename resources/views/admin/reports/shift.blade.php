@extends('admin.layout')
@section('title', 'Shift report — PredictChain Admin')
@section('content')
<div class="mb-5">
    <h1 class="font-display text-4xl uppercase leading-none">Shift — {{ $report['shift']->user?->name }}</h1>
    <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">{{ $report['shift']->branch?->name }} · {{ $report['shift']->opened_at->format('j M Y, H:i') }} → {{ $report['shift']->closed_at?->format('j M Y, H:i') ?? 'still open' }}</p>
</div>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="card-hard p-4"><p class="label-hard">Cash sales</p><p class="font-display text-3xl">{{ money($report['cash_sales_minor']) }}</p></div>
    <div class="card-hard p-4"><p class="label-hard">Card sales</p><p class="font-display text-3xl">{{ money($report['card_sales_minor']) }}</p></div>
    <div class="card-hard p-4"><p class="label-hard">Expected cash in drawer</p><p class="font-display text-3xl">{{ money($report['expected_cash_minor']) }}</p></div>
    <div class="card-hard {{ $report['difference_minor'] !== 0 ? 'bg-predictchain-red text-predictchain-cream' : 'bg-predictchain-mustard' }} p-4">
        <p class="label-hard">Difference</p>
        <p class="font-display text-3xl">{{ money($report['difference_minor']) }}</p>
        <p class="text-xs font-semibold">{{ $report['difference_minor'] === 0 ? 'Drawer balanced.' : 'Counted vs expected — investigate before signing off.' }}</p>
    </div>
</div>

<section class="card-hard mt-6 p-4">
    <h2 class="font-display text-xl uppercase">Reconciliation</h2>
    <dl class="mt-2 max-w-md space-y-1 text-sm">
        <div class="flex justify-between"><dt>Opening float</dt><dd class="font-bold">{{ money((int) $report['shift']->opening_cash_minor) }}</dd></div>
        <div class="flex justify-between"><dt>Cash sales</dt><dd class="font-bold">{{ money($report['cash_sales_minor']) }}</dd></div>
        <div class="flex justify-between"><dt>Paid in</dt><dd class="font-bold">{{ money($report['paid_in_minor']) }}</dd></div>
        <div class="flex justify-between"><dt>Paid out</dt><dd class="font-bold">−{{ money($report['paid_out_minor']) }}</dd></div>
        <div class="flex justify-between border-t-[3px] border-predictchain-charcoal pt-1"><dt class="font-extrabold uppercase">Expected cash</dt><dd class="font-display">{{ money($report['expected_cash_minor']) }}</dd></div>
        <div class="flex justify-between"><dt>Counted cash</dt><dd class="font-bold">{{ money($report['counted_cash_minor']) }}</dd></div>
        @if ($report['shift']->close_note)<div class="flex justify-between"><dt>Close note</dt><dd class="font-bold">{{ $report['shift']->close_note }}</dd></div>@endif
    </dl>
</section>

<section class="card-hard mt-6 p-4">
    <h2 class="font-display text-xl uppercase">Cash movements</h2>
    @forelse ($report['movements'] as $movement)
        <p class="flex justify-between border-b border-predictchain-charcoal/10 py-1.5 text-sm">
            <span class="font-bold">{{ $movement->type }} — {{ $movement->reason ?? 'no reason recorded' }}</span>
            <span>{{ money($movement->amount_minor) }}</span>
        </p>
    @empty
        <p class="py-2 text-sm font-semibold">No cash movements this shift.</p>
    @endforelse
</section>
@endsection
