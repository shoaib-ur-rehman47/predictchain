<div>
    <div class="mb-5">
        <h1 class="font-display text-4xl uppercase leading-none">Customers</h1>
        <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">Profiles, order history, notes, blocklist. Blocked customers cannot place online orders.</p>
    </div>

    @if ($notice)<p class="mb-4 border-[3px] border-predictchain-charcoal bg-predictchain-leaf/15 px-4 py-3 text-sm font-bold" role="status">{{ $notice }}</p>@endif

    <div class="mb-4 flex flex-wrap gap-3">
        <input wire:model.live.debounce.300ms="search" type="search" placeholder="Name, phone, or email…" aria-label="Search customers" class="input-hard !w-72">
        <button wire:click="$set('filter', 'all')" class="chip {{ $filter === 'all' ? 'is-active' : '' }}" aria-pressed="{{ $filter === 'all' ? 'true' : 'false' }}">All</button>
        <button wire:click="$set('filter', 'blocked')" class="chip {{ $filter === 'blocked' ? 'is-active' : '' }}" aria-pressed="{{ $filter === 'blocked' ? 'true' : 'false' }}">Blocked only</button>
    </div>

    <div class="grid gap-4 lg:grid-cols-5">
        <section class="card-hard overflow-x-auto p-0 lg:col-span-3" aria-label="Customers table">
            <table class="w-full min-w-[520px] text-left text-sm">
                <thead>
                    <tr class="border-b-[3px] border-predictchain-charcoal bg-predictchain-mustard">
                        <th class="px-3 py-2">Customer</th>
                        <th class="px-3 py-2">Orders</th>
                        <th class="px-3 py-2 text-right">Lifetime</th>
                        <th class="px-3 py-2">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($customers as $customer)
                        <tr wire:click="selectCustomer({{ $customer->id }})" class="cursor-pointer border-b border-predictchain-charcoal/10 hover:bg-predictchain-mustard/30 {{ $selectedCustomerId === $customer->id ? 'bg-predictchain-mustard/40' : '' }}">
                            <td class="px-3 py-2 font-bold">{{ $customer->name }}<span class="block text-xs font-medium text-predictchain-charcoal/60">{{ $customer->phone }} · {{ $customer->email ?? 'no email' }}</span></td>
                            <td class="px-3 py-2">{{ $customer->orders_count }}</td>
                            <td class="px-3 py-2 text-right font-display">{{ money((int) ($customer->lifetime_minor ?? 0)) }}</td>
                            <td class="px-3 py-2">@if ($customer->is_blocked)<span class="chip !border-predictchain-red !text-predictchain-red">Blocked</span>@else<span class="chip is-active">Active</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-3 py-8 text-center font-semibold">No customers match.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="px-3 py-3">{{ $customers->links() }}</div>
        </section>

        <section class="card-hard p-4 lg:col-span-2" aria-label="Customer detail">
            @if ($selected)
                <h2 class="font-display text-xl uppercase">{{ $selected->name }}</h2>
                <p class="text-sm font-semibold text-predictchain-charcoal/70">{{ $selected->phone }} · {{ $selected->email ?? 'no email' }} · since {{ $selected->created_at->format('j M Y') }}</p>
                @if ($selected->defaultAddress())
                    <p class="mt-1 text-sm">Default address: {{ $selected->defaultAddress()->address_line }}, {{ $selected->defaultAddress()->area }}, {{ $selected->defaultAddress()->city }}</p>
                @endif

                <h3 class="label-hard mt-5">Order history</h3>
                @forelse ($selected->orders->take(10) as $order)
                    <p class="flex justify-between border-b border-predictchain-charcoal/10 py-1.5 text-sm">
                        <span class="font-bold">#{{ $order->order_number }} · {{ $order->created_at->format('j M Y') }} · {{ str_replace('_', ' ', $order->status->value) }}</span>
                        <span>{{ money($order->total_minor) }}</span>
                    </p>
                @empty
                    <p class="py-2 text-sm font-semibold">No orders yet.</p>
                @endforelse

                <h3 class="label-hard mt-5">Internal notes</h3>
                <form wire:submit="saveNotes" class="space-y-2">
                    <textarea wire:model="notes" rows="3" class="input-hard" placeholder="e.g. Prefers no onions. Always tips the rider."></textarea>
                    <button type="submit" class="btn btn-primary !min-h-10">Save notes</button>
                </form>

                <button wire:click="toggleBlock" wire:confirm="{{ $selected->is_blocked ? 'Unblock this customer?' : 'Block this customer? They will not be able to order online.' }}" class="btn {{ $selected->is_blocked ? 'btn-mustard' : 'btn-ghost' }} mt-4">
                    {{ $selected->is_blocked ? 'Remove from blocklist' : 'Add to blocklist' }}
                </button>
            @else
                <p class="py-8 text-center font-semibold">Pick a customer to see their history and notes.</p>
            @endif
        </section>
    </div>
</div>
