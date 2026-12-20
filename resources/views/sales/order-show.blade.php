@extends('layouts.staff')

@section('content')
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="font-display text-4xl uppercase">Order {{ $order->order_number }}</h1>
        <p class="mt-1 text-sm text-predictchain-charcoal/70">
            {{ ucfirst(str_replace('_', ' ', $order->channel->value)) }} ·
            {{ ucfirst($order->fulfillment->value) }} ·
            {{ $order->created_at->format('d M Y, h:i A') }}
            @if ($order->table) · Table {{ $order->table->number }} @endif
            @if ($order->token_number) · Token {{ $order->token_number }} @endif
        </p>
    </div>
    <span class="sticker">{{ str_replace('_', ' ', $order->status->value) }}</span>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-3">
    <section class="card-hard p-5 lg:col-span-2" aria-label="Items">
        <h2 class="font-display text-2xl uppercase">Items</h2>
        <ul class="mt-3 divide-y divide-predictchain-charcoal/10">
            @foreach ($order->items as $line)
                <li class="py-3">
                    <div class="flex justify-between gap-4">
                        <span class="font-bold">{{ $line->quantity }}x {{ $line->name }}</span>
                        <x-price :amount="$line->line_total_minor" />
                    </div>
                    @foreach ($line->addons as $addon)
                        <p class="pl-6 text-sm text-predictchain-charcoal/70">+ {{ $addon->name }} x{{ $addon->quantity }}</p>
                    @endforeach
                    @if ($line->removed_ingredients)<p class="pl-6 text-sm font-bold text-predictchain-red">No: {{ implode(', ', (array) $line->removed_ingredients) }}</p>@endif
                    @if ($line->special_note)<p class="pl-6 text-sm italic">{{ $line->special_note }}</p>@endif
                </li>
            @endforeach
        </ul>
        <dl class="mt-4 space-y-1 border-t-[3px] border-predictchain-charcoal pt-3 text-sm">
            <div class="flex justify-between"><dt>Subtotal</dt><dd><x-price :amount="$order->subtotal_minor" /></dd></div>
            @if ($order->discount_minor > 0)<div class="flex justify-between"><dt>Discount</dt><dd>− <x-price :amount="$order->discount_minor" /></dd></div>@endif
            @if ($order->service_charge_minor > 0)<div class="flex justify-between"><dt>Service charge</dt><dd><x-price :amount="$order->service_charge_minor" /></dd></div>@endif
            <div class="flex justify-between"><dt>Tax</dt><dd><x-price :amount="$order->tax_minor" /></dd></div>
            @if ($order->delivery_fee_minor > 0)<div class="flex justify-between"><dt>Delivery</dt><dd><x-price :amount="$order->delivery_fee_minor" /></dd></div>@endif
            <div class="flex justify-between font-display text-xl uppercase"><dt>Total</dt><dd><x-price :amount="$order->total_minor" /></dd></div>
        </dl>
    </section>

    <div class="space-y-6">
        <section class="card-hard p-5" aria-label="Customer and payments">
            <h2 class="font-display text-2xl uppercase">Customer</h2>
            <p class="mt-2 text-sm">{{ $order->customer_name ?? 'Walk-in' }}</p>
            @if ($order->customer_phone)<p class="text-sm">{{ $order->customer_phone }}</p>@endif
            @if ($order->delivery_address)<p class="mt-1 text-sm">{{ $order->delivery_address }}</p>@endif
            <h3 class="mt-5 font-display text-xl uppercase">Payments</h3>
            @forelse ($order->payments as $payment)
                <p class="mt-1 flex justify-between text-sm">
                    <span>{{ ucfirst($payment->method->value) }} · {{ $payment->status->value }}</span>
                    <x-price :amount="$payment->amount_minor" />
                </p>
            @empty
                <p class="mt-1 text-sm text-predictchain-charcoal/70">No payments recorded yet.</p>
            @endforelse
            <div class="mt-4 flex gap-2">
                <a class="btn btn-mustard" href="{{ route('pos.orders.receipt', $order) }}" target="_blank" rel="noopener">Receipt</a>
                <a class="btn btn-ghost" href="{{ route('pos.orders.kitchen-ticket', $order) }}" target="_blank" rel="noopener">Kitchen ticket</a>
            </div>
        </section>

        <section class="card-hard p-5" aria-label="Timeline">
            <h2 class="font-display text-2xl uppercase">Timeline</h2>
            <ol class="mt-3 space-y-2 text-sm">
                @forelse ($order->statusHistory as $entry)
                    <li>
                        <span class="font-bold">{{ $entry->from_status ? str_replace('_', ' ', $entry->from_status).' → ' : '' }}{{ str_replace('_', ' ', $entry->to_status) }}</span>
                        <span class="text-predictchain-charcoal/70">· {{ $entry->created_at->format('h:i A') }}</span>
                        @if ($entry->note)<p class="text-predictchain-charcoal/70">{{ $entry->note }}</p>@endif
                    </li>
                @empty
                    <li class="text-predictchain-charcoal/70">No status changes recorded yet.</li>
                @endforelse
            </ol>
        </section>
    </div>
</div>
@endsection
