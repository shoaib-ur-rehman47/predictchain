<div class="space-y-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-display text-4xl uppercase">Sales dashboard</h1>
            <p class="text-sm text-predictchain-charcoal/70">Your queue, your orders, your shift — nothing else.</p>
        </div>
        <a href="{{ route('pos.index') }}" class="btn btn-primary">New sale (POS)</a>
    </div>

    @if ($error)<p class="border-[3px] border-predictchain-red bg-predictchain-red/10 px-4 py-3 font-bold" role="alert">{{ $error }}</p>@endif
    @if ($notice)<p class="border-[3px] border-predictchain-charcoal bg-predictchain-mustard px-4 py-3 font-bold" role="status">{{ $notice }}</p>@endif

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="card-hard p-5">
            <p class="label-hard">Today's completed sales</p>
            <p class="font-display text-3xl"><x-price :amount="$commission['sales_minor']" /></p>
            <p class="text-sm">{{ $commission['orders_count'] }} orders</p>
        </div>
        <div class="card-hard p-5">
            <p class="label-hard">My commission ({{ $commission['rate'] }}%)</p>
            <p class="font-display text-3xl"><x-price :amount="$commission['commission_minor']" /></p>
            <p class="text-sm">Paid on completed orders only</p>
        </div>
        <div class="card-hard p-5">
            <p class="label-hard">Monthly target</p>
            @if ($commission['target_minor'] > 0)
                <p class="font-display text-3xl">{{ $commission['target_progress_percent'] }}%</p>
                <p class="text-sm">of <x-price :amount="$commission['target_minor']" /></p>
            @else
                <p class="font-display text-3xl">—</p>
                <p class="text-sm">No target set</p>
            @endif
        </div>
    </div>

    <section aria-label="Incoming online orders">
        <h2 class="font-display text-2xl uppercase">Incoming online orders</h2>
        @if ($incoming->isEmpty())
            <p class="mt-2 text-sm text-predictchain-charcoal/70">Nothing waiting. New online and phone orders land here.</p>
        @else
            <ul class="mt-3 space-y-3">
                @foreach ($incoming as $order)
                    <li class="card-hard p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-display text-xl uppercase">{{ $order->order_number }}</span>
                            <span class="sticker">{{ str_replace('_', ' ', $order->status->value) }}</span>
                        </div>
                        <p class="mt-1 text-sm">
                            {{ $order->customer_name ?? 'Guest' }} · {{ $order->items->count() }} lines ·
                            <x-price :amount="$order->total_minor" /> ·
                            {{ $order->created_at->diffForHumans() }}
                        </p>
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <label class="label-hard !mb-0" for="prep-{{ $order->id }}">Prep (min)</label>
                            <input id="prep-{{ $order->id }}" type="number" min="5" max="120" wire:model="prepMinutes" class="input-hard !w-24">
                            <button type="button" class="btn btn-primary" wire:click="acceptOrder({{ $order->id }})">Accept</button>
                            <input type="text" wire:model="rejectReason" placeholder="Reject reason…" class="input-hard max-w-xs" aria-label="Reject reason">
                            <button type="button" class="btn btn-ghost" wire:click="rejectOrder({{ $order->id }})">Reject</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section aria-label="My orders today">
        <h2 class="font-display text-2xl uppercase">My orders today</h2>
        @if ($myOrdersToday->isEmpty())
            <p class="mt-2 text-sm text-predictchain-charcoal/70">No orders yet today.</p>
        @else
            <ul class="mt-3 divide-y divide-predictchain-charcoal/10">
                @foreach ($myOrdersToday as $order)
                    <li class="flex justify-between py-2">
                        <a class="font-bold underline underline-offset-2" href="{{ route('sales.orders.show', $order) }}">{{ $order->order_number }}</a>
                        <span class="text-sm">{{ str_replace('_', ' ', $order->status->value) }} · <x-price :amount="$order->total_minor" /></span>
                    </li>
                @endforeach
            </ul>
        @endif
        <div class="mt-4"><livewire:sales.my-orders /></div>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        <livewire:sales.phone-order-entry />
        <div class="space-y-6">
            <livewire:sales.customer-lookup />
            <livewire:sales.daily-close />
        </div>
    </div>
</div>
