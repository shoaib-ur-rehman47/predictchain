@extends('layouts.guest')

@section('title', 'Order '.$order->order_number.' — '.config('predictchain.name'))

@section('content')
<div class="mx-auto max-w-3xl">
    @if (session('payment_error'))
        <p class="mb-4 border border-chilli-bright bg-surface px-4 py-3 font-bold" role="alert">{{ session('payment_error') }}</p>
    @endif

    @if ($order->status->value === 'received')
        <div class="border border-gold/40 bg-amber p-6 text-ink shadow-xl">
            <p class="font-display text-3xl tracking-wide sm:text-4xl">Order in. The grill is on.</p>
            <p class="mt-2 text-lg font-bold">Order {{ $order->order_number }} · {{ $order->fulfillment->value === 'delivery' ? 'Delivery' : 'Pickup' }} · <x-price :amount="$order->total_minor" /></p>
            <p class="mt-2 leading-relaxed">The branch has your order{{ $order->fulfillment->value === 'delivery' ? ' and will send it out hot' : ' — come and collect it in about '.($order->items->first()?->item?->prep_time_minutes ?? 15).' minutes' }}. Keep your order number: it is also your tracking code.</p>
        </div>
    @elseif ($order->status->value === 'pending_payment')
        <div class="border border-gold/40 bg-surface p-6 shadow-xl">
            <p class="font-display text-3xl tracking-wide sm:text-4xl">Order saved — payment still needed</p>
            <p class="mt-2 leading-relaxed">Order {{ $order->order_number }} is in, but the kitchen starts only once payment clears. Total: <strong><x-price :amount="$order->total_minor" /></strong>.</p>

                <p class="mt-3 leading-relaxed">We will send your payment link by SMS to {{ $order->customer_phone }}. If nothing arrives in 10 minutes, call the branch with your order number.</p>
        </div>
    @else
        <div class="border border-gold/40 bg-surface p-6 shadow-xl">
            <p class="font-display text-3xl tracking-wide sm:text-4xl">Order {{ $order->order_number }}</p>
            <p class="mt-2 text-lg font-bold">Status: {{ ucfirst(str_replace('_', ' ', $order->status->value)) }}</p>
        </div>
    @endif

    <div class="card-hard mt-6 p-6">
        <h2 class="font-display text-2xl tracking-wide">What you ordered</h2>
        <ul class="mt-3 divide-y-2 divide-gold/20">
            @foreach ($order->items as $line)
                <li class="flex justify-between gap-4 py-2 text-sm">
                    <span>{{ $line->quantity }} × {{ $line->name }}
                        @foreach ($line->addons as $addon) <span class="text-muted">+ {{ $addon->name }}</span> @endforeach
                        @if ($line->removed_ingredients) <span class="text-muted">· no {{ implode(', ', $line->removed_ingredients) }}</span> @endif
                    </span>
                    <span class="font-bold whitespace-nowrap"><x-price :amount="$line->line_total_minor" /></span>
                </li>
            @endforeach
        </ul>
        <dl class="mt-3 space-y-1 border-t-2 border-gold/40 pt-3 text-sm">
            <div class="flex justify-between"><dt>Subtotal</dt><dd class="font-bold"><x-price :amount="$order->subtotal_minor" /></dd></div>
            @if ($order->discount_minor > 0) <div class="flex justify-between"><dt>Discount</dt><dd class="font-bold">−<x-price :amount="$order->discount_minor" /></dd></div> @endif
            @if ($order->service_charge_minor > 0) <div class="flex justify-between"><dt>Service charge</dt><dd class="font-bold"><x-price :amount="$order->service_charge_minor" /></dd></div> @endif
            <div class="flex justify-between"><dt>Sales tax</dt><dd class="font-bold"><x-price :amount="$order->tax_minor" /></dd></div>
            @if ($order->delivery_fee_minor > 0) <div class="flex justify-between"><dt>Delivery fee</dt><dd class="font-bold"><x-price :amount="$order->delivery_fee_minor" /></dd></div> @endif
            <div class="flex justify-between font-display text-2xl"><dt>Total</dt><dd><x-price :amount="$order->total_minor" /></dd></div>
        </dl>
        <dl class="mt-4 space-y-1 text-sm">
            <div class="flex justify-between"><dt>Branch</dt><dd class="font-bold">{{ $order->branch?->name }}</dd></div>
            @if ($order->delivery_address) <div class="flex justify-between gap-4"><dt>Deliver to</dt><dd class="text-right font-bold">{{ $order->delivery_address }}</dd></div> @endif
            @if ($order->scheduled_for) <div class="flex justify-between"><dt>Scheduled for</dt><dd class="font-bold">{{ $order->scheduled_for->timezone(config('predictchain.timezone'))->format('d M Y, h:i A') }}</dd></div> @endif
            <div class="flex justify-between"><dt>Payment</dt><dd class="font-bold">{{ $order->payments->first()?->method->value ?? '—' }} · {{ $order->payments->first()?->status->value ?? '' }}</dd></div>
        </dl>

        <h3 class="mt-6 font-display text-xl tracking-wide">Timeline</h3>
        <ul class="mt-2 space-y-1 text-sm">
            @foreach ($order->statusHistory as $row)
                <li class="flex justify-between gap-4">
                    <span>{{ $row->from_status ? ucfirst(str_replace('_', ' ', $row->from_status)).' → ' : '' }}{{ ucfirst(str_replace('_', ' ', $row->to_status)) }}</span>
                    <span class="whitespace-nowrap text-muted">{{ $row->created_at->timezone(config('predictchain.timezone'))->format('d M, h:i A') }}</span>
                </li>
            @endforeach
        </ul>

        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('track') }}" class="btn btn-primary">Track this order</a>
            <a href="{{ route('menu') }}" class="btn btn-ghost">Order something else</a>
        </div>
    </div>
</div>
@endsection
