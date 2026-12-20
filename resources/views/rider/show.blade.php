@extends('layouts.staff')

@section('content')
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="font-display text-4xl uppercase">Delivery {{ $order->order_number }}</h1>
        <p class="mt-1 text-sm text-predictchain-charcoal/70">
            {{ ucfirst($order->fulfillment->value) }} · {{ $order->branch?->name }} · {{ $order->created_at->format('d M Y, h:i A') }}
        </p>
    </div>
    <span class="sticker">{{ str_replace('_', ' ', $order->status->value) }}</span>
</div>

@if (session('error'))
    <p class="mt-4 border-2 border-predictchain-charcoal bg-predictchain-red px-4 py-3 font-semibold text-white" role="alert">{{ session('error') }}</p>
@endif

<div class="mt-6 grid gap-6 lg:grid-cols-3">
    <section class="card-hard p-5 lg:col-span-2" aria-label="Items">
        <h2 class="font-display text-2xl uppercase">Items to hand over</h2>
        <ul class="mt-3 space-y-2">
            @foreach ($order->items as $line)
                <li class="flex justify-between gap-3 border-b-2 border-dashed border-predictchain-charcoal/20 pb-2 text-sm">
                    <span class="font-semibold">{{ $line->quantity }} × {{ $line->name }}</span>
                    <span class="font-bold">{{ money($line->line_total_minor) }}</span>
                </li>
            @endforeach
        </ul>
        @if ($order->special_note)
            <p class="mt-3 border-2 border-predictchain-charcoal bg-predictchain-mustard px-3 py-2 text-sm font-semibold">Note: {{ $order->special_note }}</p>
        @endif
        <p class="mt-4 text-right font-display text-2xl uppercase">Collect {{ money($order->total_minor) }}</p>
    </section>

    <section class="card-hard p-5" aria-label="Drop-off">
        <h2 class="font-display text-2xl uppercase">Drop-off</h2>
        <p class="mt-3 font-bold">{{ $order->customer_name }}</p>
        <p class="text-sm font-semibold">{{ $order->customer_phone }}</p>
        <p class="mt-2 text-sm">{{ $order->delivery_address ?? 'Pickup order — customer collects at the branch.' }}</p>

        @if (in_array($order->status->value, ['ready', 'out_for_delivery'], true))
            <form method="POST" action="{{ route('deliveries.delivered', $order) }}" class="mt-5">
                @csrf
                <button type="submit" class="btn w-full">Mark delivered</button>
            </form>
        @endif
        <a href="{{ route('deliveries.index') }}" class="btn btn-ghost mt-3 w-full">Back to my deliveries</a>
    </section>
</div>
@endsection
