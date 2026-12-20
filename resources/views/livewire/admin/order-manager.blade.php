<div>
    <div class="mb-5">
        <h1 class="font-display text-4xl uppercase leading-none">Orders</h1>
        <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">Search, change status, refund, reassign. Every change is written to the timeline and the audit log.</p>
    </div>

    @if ($notice)<p class="mb-4 border-[3px] border-predictchain-charcoal bg-predictchain-leaf/15 px-4 py-3 text-sm font-bold" role="status">{{ $notice }}</p>@endif
    @if ($error)<p class="mb-4 border-[3px] border-predictchain-charcoal bg-predictchain-red/15 px-4 py-3 text-sm font-bold" role="alert">{{ $error }}</p>@endif

    <div class="mb-4 flex flex-wrap gap-3">
        <input wire:model.live.debounce.300ms="search" type="search" placeholder="Order #, name, or phone…" aria-label="Search orders" class="input-hard !w-72">
        <select wire:model.live="statusFilter" class="input-hard !w-auto" aria-label="Filter by status">
            <option value="">All statuses</option>
            @foreach (['pending_payment','received','accepted','preparing','ready','out_for_delivery','delivered','cancelled','refunded','open','sent_to_kitchen','served','paid','closed','voided'] as $s)
                <option value="{{ $s }}">{{ str_replace('_', ' ', $s) }}</option>
            @endforeach
        </select>
        <select wire:model.live="channelFilter" class="input-hard !w-auto" aria-label="Filter by channel">
            <option value="">All channels</option>
            @foreach (['online','dine_in','counter','takeaway','phone'] as $c)<option value="{{ $c }}">{{ str_replace('_', ' ', $c) }}</option>@endforeach
        </select>
        <select wire:model.live="branchFilter" class="input-hard !w-auto" aria-label="Filter by branch">
            <option value="">All branches</option>
            @foreach ($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
        </select>
        <input wire:model.live="dateFilter" type="date" class="input-hard !w-auto" aria-label="Filter by date">
    </div>

    <div class="grid gap-4 lg:grid-cols-5">
        <section class="card-hard overflow-x-auto p-0 lg:col-span-3" aria-label="Orders table">
            <table class="w-full min-w-[560px] text-left text-sm">
                <thead>
                    <tr class="border-b-[3px] border-predictchain-charcoal bg-predictchain-mustard">
                        <th class="px-3 py-2">Order</th>
                        <th class="px-3 py-2">Customer</th>
                        <th class="px-3 py-2">Channel</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2 text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr wire:click="selectOrder({{ $order->id }})" class="cursor-pointer border-b border-predictchain-charcoal/10 hover:bg-predictchain-mustard/30 {{ $selectedOrderId === $order->id ? 'bg-predictchain-mustard/40' : '' }}">
                            <td class="px-3 py-2 font-bold">#{{ $order->order_number }}<span class="block text-xs font-medium text-predictchain-charcoal/60">{{ $order->created_at->format('j M, H:i') }} · {{ $order->branch?->name }}</span></td>
                            <td class="px-3 py-2">{{ $order->customer?->name ?? $order->customer_name ?? 'Guest' }}<span class="block text-xs text-predictchain-charcoal/60">{{ $order->customer?->phone ?? $order->customer_phone }}</span></td>
                            <td class="px-3 py-2 capitalize">{{ str_replace('_', ' ', $order->channel->value) }}</td>
                            <td class="px-3 py-2"><span class="chip">{{ str_replace('_', ' ', $order->status->value) }}</span></td>
                            <td class="px-3 py-2 text-right font-display">{{ money($order->total_minor) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-8 text-center font-semibold">No orders match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="px-3 py-3">{{ $orders->links() }}</div>
        </section>

        <section class="card-hard p-4 lg:col-span-2" aria-label="Order detail">
            @if ($selected)
                <h2 class="font-display text-xl uppercase">Order #{{ $selected->order_number }}</h2>
                <p class="text-sm font-semibold text-predictchain-charcoal/70">
                    {{ $selected->customer?->name ?? $selected->customer_name ?? 'Guest' }} · {{ $selected->customer?->phone ?? $selected->customer_phone }} ·
                    {{ str_replace('_', ' ', $selected->channel->value) }} / {{ $selected->fulfillment?->value ?? '—' }} ·
                    {{ $selected->branch?->name }}
                    @if ($selected->table) · Table {{ $selected->table->number }} @endif
                    @if ($selected->token_number) · Token {{ $selected->token_number }} @endif
                </p>

                <table class="mt-3 w-full text-sm">
                    <tbody>
                        @foreach ($selected->items as $line)
                            <tr class="border-b border-predictchain-charcoal/10">
                                <td class="py-2 font-bold">{{ $line->quantity }}× {{ $line->name }}
                                    @if ($line->variant)<span class="font-medium text-predictchain-charcoal/60">({{ $line->variant->name }})</span>@endif
                                    @if ($line->addons->isNotEmpty())<span class="block text-xs font-medium">+ {{ $line->addons->map(fn ($a) => $a->name ?: $a->addon?->name)->filter()->join(', ') }}</span>@endif
                                    @if ($line->special_note)<span class="block text-xs font-medium italic">Note: {{ $line->special_note }}</span>@endif
                                </td>
                                <td class="py-2 text-right">{{ money($line->line_total_minor) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <dl class="mt-2 space-y-1 text-sm">
                    <div class="flex justify-between"><dt>Subtotal</dt><dd class="font-bold">{{ money($selected->subtotal_minor) }}</dd></div>
                    <div class="flex justify-between"><dt>Tax</dt><dd class="font-bold">{{ money($selected->tax_minor) }}</dd></div>
                    <div class="flex justify-between"><dt>Delivery fee</dt><dd class="font-bold">{{ money($selected->delivery_fee_minor) }}</dd></div>
                    <div class="flex justify-between"><dt>Discount</dt><dd class="font-bold">−{{ money($selected->discount_minor) }}</dd></div>
                    <div class="flex justify-between border-t-[3px] border-predictchain-charcoal pt-1 text-base"><dt class="font-extrabold uppercase">Total</dt><dd class="font-display">{{ money($selected->total_minor) }}</dd></div>
                    <div class="flex justify-between"><dt>Payments</dt><dd class="font-bold">{{ $selected->payments->map(fn ($p) => ucfirst($p->method->value).' '.money($p->amount_minor).' ('.$p->status->value.')')->join(', ') ?: 'None recorded' }}</dd></div>
                    @if ($selected->refunds->isNotEmpty())
                        <div class="flex justify-between"><dt>Refunds</dt><dd class="font-bold text-predictchain-red">{{ $selected->refunds->map(fn ($r) => money($r->amount_minor).' — '.$r->reason)->join('; ') }}</dd></div>
                    @endif
                </dl>

                <h3 class="label-hard mt-5">Change status</h3>
                @if ($allowedNext)
                    <form wire:submit="changeStatus" class="flex flex-wrap gap-2">
                        <select wire:model="newStatus" class="input-hard !w-auto" aria-label="New status">
                            <option value="">Move to…</option>
                            @foreach ($allowedNext as $next)<option value="{{ $next }}">{{ str_replace('_', ' ', $next) }}</option>@endforeach
                        </select>
                        <input wire:model="statusNote" placeholder="Note (optional)" class="input-hard !w-44" aria-label="Status note">
                        <button type="submit" class="btn btn-primary !min-h-10">Update</button>
                    </form>
                @else
                    <p class="text-sm font-semibold">This order is in a terminal state — no further moves.</p>
                @endif

                <h3 class="label-hard mt-5">Refund</h3>
                <form wire:submit="refundOrder" class="flex flex-wrap gap-2">
                    <input wire:model="refundAmount" type="number" step="0.01" min="0" placeholder="Amount (Rs)" class="input-hard !w-36" aria-label="Refund amount in rupees">
                    <input wire:model="refundReason" placeholder="Reason (required)" class="input-hard !w-44" aria-label="Refund reason">
                    <button type="submit" class="btn btn-ghost !min-h-10">Record refund</button>
                </form>

                <h3 class="label-hard mt-5">Reassign salesperson</h3>
                <form wire:submit="reassign" class="flex flex-wrap gap-2">
                    <select wire:model="reassignTo" class="input-hard !w-auto" aria-label="New salesperson">
                        <option value="">Pick salesperson…</option>
                        @foreach ($salespeople as $person)<option value="{{ $person->id }}">{{ $person->name }}</option>@endforeach
                    </select>
                    <button type="submit" class="btn btn-ghost !min-h-10">Reassign</button>
                </form>

                <h3 class="label-hard mt-5">Assign rider</h3>
                <form wire:submit="assignRider" class="flex flex-wrap gap-2">
                    <select wire:model="assignRiderTo" class="input-hard !w-auto" aria-label="Rider for this delivery">
                        <option value="">Pick rider…</option>
                        @foreach ($riders as $rider)<option value="{{ $rider->id }}">{{ $rider->name }}</option>@endforeach
                    </select>
                    <button type="submit" class="btn btn-ghost !min-h-10">Assign rider</button>
                </form>
                @if ($selected->rider)
                    <p class="mt-1 text-sm font-semibold">Currently: {{ $selected->rider->name }}</p>
                @endif

                <h3 class="label-hard mt-5">Timeline</h3>
                <ol class="space-y-2 border-l-[3px] border-predictchain-charcoal pl-3">
                    @forelse ($selected->statusHistory as $event)
                        <li class="text-sm">
                            <span class="font-bold">{{ $event->from_status ? str_replace('_', ' ', $event->from_status).' → ' : '' }}{{ str_replace('_', ' ', $event->to_status) }}</span>
                            <span class="block text-xs text-predictchain-charcoal/60">{{ $event->created_at->format('j M Y, H:i') }} · {{ $event->changedBy?->name ?? 'system' }}@if ($event->note) · {{ $event->note }}@endif</span>
                        </li>
                    @empty
                        <li class="text-sm font-semibold">No status events recorded yet.</li>
                    @endforelse
                </ol>
            @else
                <p class="py-8 text-center font-semibold">Pick an order on the left to see its detail, timeline, and actions.</p>
            @endif
        </section>
    </div>
</div>
