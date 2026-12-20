@extends('layouts.staff')

@section('content')
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="font-display text-4xl uppercase">My deliveries</h1>
        <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">Only the orders assigned to you. Newest first — ready and out-for-delivery orders on top.</p>
    </div>
    <span class="sticker">{{ $orders->total() }} assigned</span>
</div>

@if (session('status'))
    <p class="mt-4 border-2 border-predictchain-charcoal bg-predictchain-mustard px-4 py-3 font-semibold" role="status">{{ session('status') }}</p>
@endif
@if (session('error'))
    <p class="mt-4 border-2 border-predictchain-charcoal bg-predictchain-red px-4 py-3 font-semibold text-white" role="alert">{{ session('error') }}</p>
@endif

<div class="mt-6 space-y-3">
    @forelse ($orders as $order)
        <a href="{{ route('deliveries.show', $order) }}" class="card-hard block p-4 hover:-translate-y-0.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="font-display text-xl uppercase">Order {{ $order->order_number }}</span>
                <span class="sticker">{{ str_replace('_', ' ', $order->status->value) }}</span>
            </div>
            <p class="mt-1 text-sm font-semibold">{{ $order->customer_name }} · {{ $order->branch?->name }}</p>
            <p class="text-sm text-predictchain-charcoal/70">{{ $order->delivery_address ?? 'Pickup — no delivery address' }}</p>
            <p class="mt-1 text-sm font-bold">{{ money($order->total_minor) }} · {{ $order->items->sum('quantity') }} item(s) · {{ $order->created_at->format('d M Y, h:i A') }}</p>
        </a>
    @empty
        <div class="card-hard p-6 text-center">
            <p class="font-display text-2xl uppercase">No deliveries assigned</p>
            <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">New orders assigned to you will show up here.</p>
        </div>
    @endforelse
</div>

<div class="mt-6">{{ $orders->links() }}</div>
@endsection
