<div>
    <div class="flex flex-wrap gap-2" role="group" aria-label="Filter by status">
        <button type="button" class="chip" wire:click="setStatusFilter('all')">All</button>
        @foreach (['open', 'sent_to_kitchen', 'preparing', 'ready', 'served', 'paid', 'closed', 'received', 'accepted', 'delivered'] as $status)
            <button type="button" class="chip" wire:click="setStatusFilter('{{ $status }}')">{{ str_replace('_', ' ', $status) }}</button>
        @endforeach
    </div>

    @if ($orders->isEmpty())
        <x-empty-state title="No orders here yet">
            Orders you take will show up here, newest first.
        </x-empty-state>
    @else
        <ul class="mt-3 divide-y divide-predictchain-charcoal/10">
            @foreach ($orders as $order)
                <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <a class="font-bold underline underline-offset-2" href="{{ route('sales.orders.show', $order) }}">{{ $order->order_number }}</a>
                    <span class="text-sm">{{ $order->created_at->format('h:i A') }} · {{ str_replace('_', ' ', $order->status->value) }}</span>
                    <x-price :amount="$order->total_minor" />
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</div>
