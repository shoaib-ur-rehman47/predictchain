<section class="card-hard p-5" aria-label="Customer lookup">
    <h2 class="font-display text-2xl uppercase">Customer lookup</h2>

    @if ($notice)<p class="mt-3 border-[3px] border-predictchain-charcoal bg-predictchain-mustard px-4 py-3 font-bold" role="status">{{ $notice }}</p>@endif
    @if ($error)<p class="mt-3 border-[3px] border-predictchain-red bg-predictchain-red/10 px-4 py-3 font-bold" role="alert">{{ $error }}</p>@endif

    <div class="mt-3 flex gap-2">
        <input type="tel" wire:model="phone" placeholder="03XX-XXXXXXX" class="input-hard flex-1" aria-label="Customer phone number" wire:keydown.enter="search">
        <button type="button" class="btn btn-primary" wire:click="search">Search</button>
    </div>

    @if ($customer)
        <div class="mt-4">
            <p class="font-bold">{{ $customer->name }} · {{ $customer->phone }}</p>
            @if ($customer->is_blocked)
                <p class="mt-1 font-bold text-predictchain-red" role="alert">This customer is blocked. Do not take new orders without a manager.</p>
            @endif
            <h3 class="mt-4 font-display text-xl uppercase">Recent orders</h3>
            <ul class="mt-2 divide-y divide-predictchain-charcoal/10">
                @forelse ($orders as $order)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <a class="font-bold underline underline-offset-2" href="{{ route('sales.orders.show', $order) }}">{{ $order->order_number }}</a>
                        <span class="text-sm">{{ $order->created_at->format('d M Y') }} · {{ str_replace('_', ' ', $order->status->value) }}</span>
                        <span class="flex items-center gap-2">
                            <x-price :amount="$order->total_minor" />
                            <button type="button" class="btn btn-mustard !min-h-9" wire:click="reorder({{ $order->id }})">Reorder</button>
                        </span>
                    </li>
                @empty
                    <li class="py-2 text-sm text-predictchain-charcoal/70">No previous orders.</li>
                @endforelse
            </ul>
        </div>
    @endif
</section>
