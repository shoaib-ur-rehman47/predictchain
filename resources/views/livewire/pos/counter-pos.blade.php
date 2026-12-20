<div
    x-data="{ drawerKicked: false }"
    x-on:pos-open-drawer.window="drawerKicked = true; setTimeout(() => drawerKicked = false, 3000)"
    x-on:print-receipt.window="window.open($event.detail.url, '_blank')"
    @keydown.window.f2.prevent="$wire.holdTab()"
    @keydown.window.f9.prevent="$wire.sendToKitchen()"
    class="space-y-6"
>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-display text-4xl uppercase">Counter POS</h1>
            <p class="text-sm text-predictchain-charcoal/70">{{ $branch->name }} · F2 hold tab · F9 send to kitchen · every price is re-checked on the server.</p>
        </div>
        <div class="flex items-center gap-3">
            @if ($shift)
                <span class="sticker">Shift open since {{ $shift->opened_at->format('h:i A') }}</span>
            @else
                <span class="sticker !bg-predictchain-red !text-predictchain-cream">No open shift — open one from Sales → Daily close</span>
            @endif
            <span x-show="drawerKicked" class="sticker" role="status">Cash drawer kicked</span>
        </div>
    </div>

    @if ($error)<p class="border-[3px] border-predictchain-red bg-predictchain-red/10 px-4 py-3 font-bold" role="alert">{{ $error }}</p>@endif
    @if ($notice)<p class="border-[3px] border-predictchain-charcoal bg-predictchain-mustard px-4 py-3 font-bold" role="status">{{ $notice }}</p>@endif

    @if ($lastOrderId)
        <div class="card-hard flex flex-wrap items-center gap-3 p-4">
            <span class="font-bold">Last order saved.</span>
            <button type="button" class="btn btn-mustard" wire:click="printReceipt">Print receipt</button>
            <a class="btn btn-ghost" href="{{ route('pos.orders.receipt', $lastOrderId) }}?format=pdf">Download PDF</a>
            <a class="btn btn-ghost" href="{{ route('pos.orders.kitchen-ticket', $lastOrderId) }}" target="_blank" rel="noopener">Kitchen ticket</a>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Menu --}}
        <section class="lg:col-span-2" aria-label="Menu">
            <div class="flex flex-wrap gap-2">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search the menu…" class="input-hard max-w-xs" aria-label="Search menu">
                <button type="button" class="chip" aria-pressed="{{ $categoryId === null ? 'true' : 'false' }}" wire:click="$set('categoryId', null)">All</button>
                @foreach ($categories as $category)
                    <button type="button" class="chip" aria-pressed="{{ $categoryId === $category->id ? 'true' : 'false' }}" wire:click="$set('categoryId', {{ $category->id }})">{{ $category->name }}</button>
                @endforeach
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3" wire:loading.class="opacity-50">
                @forelse ($items as $item)
                    <article class="card-hard card-hard-hover p-4">
                        <h3 class="font-display text-xl uppercase">{{ $item->name }}</h3>
                        <p class="mt-1"><x-price :amount="$item->base_price_minor" /></p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if ($item->variants->isEmpty())
                                <button type="button" class="btn btn-primary min-h-11 flex-1" wire:click="addItem({{ $item->id }})">Add</button>
                            @else
                                @foreach ($item->variants as $variant)
                                    <button type="button" class="btn btn-primary min-h-11" wire:click="addItem({{ $item->id }}, {{ $variant->id }})">
                                        {{ $variant->name }} · <x-price :amount="$variant->price_minor" />
                                    </button>
                                @endforeach
                            @endif
                        </div>
                    </article>
                @empty
                    <x-empty-state title="Nothing matches that search">
                        Try a different dish name or clear the category filter.
                    </x-empty-state>
                @endforelse
            </div>
        </section>

        {{-- Cart / tab --}}
        <section class="card-hard p-5" aria-label="Current tab">
            <h2 class="font-display text-2xl uppercase">Current tab</h2>

            <div class="mt-3 grid grid-cols-2 gap-2">
                <div>
                    <label class="label-hard" for="pos-channel">Channel</label>
                    <select id="pos-channel" wire:model.live="channel" class="input-hard">
                        <option value="counter">Counter</option>
                        <option value="dine_in">Dine-in</option>
                        <option value="takeaway">Takeaway</option>
                    </select>
                </div>
                <div>
                    <label class="label-hard" for="pos-table">Table</label>
                    <select id="pos-table" wire:model.live="tableId" class="input-hard">
                        <option value="">—</option>
                        @foreach ($tables as $table)
                            <option value="{{ $table->id }}">{{ $table->number }} ({{ $table->seats }} seats)</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <ul class="mt-4 divide-y divide-predictchain-charcoal/10">
                @forelse ($cart as $key => $line)
                    <li class="flex items-center justify-between gap-2 py-2">
                        <span class="font-bold">{{ $line['name'] }}</span>
                        <span class="flex items-center gap-1">
                            <button type="button" class="btn btn-ghost !min-h-9 !px-2" wire:click="setQty('{{ $key }}', {{ $line['qty'] - 1 }})" aria-label="Decrease quantity">−</button>
                            <span class="w-6 text-center font-bold">{{ $line['qty'] }}</span>
                            <button type="button" class="btn btn-ghost !min-h-9 !px-2" wire:click="setQty('{{ $key }}', {{ $line['qty'] + 1 }})" aria-label="Increase quantity">+</button>
                            <x-price :amount="$line['unit_price_minor'] * $line['qty']" />
                        </span>
                    </li>
                @empty
                    <li class="py-4 text-sm text-predictchain-charcoal/70">Cart is empty — tap a dish to start a tab.</li>
                @endforelse
            </ul>

            <p class="mt-3 flex justify-between border-t-[3px] border-predictchain-charcoal pt-3 font-display text-xl uppercase">
                <span>Subtotal</span><span><x-price :amount="$cartSubtotalMinor" /></span>
            </p>

            <div class="mt-4 space-y-3">
                <div>
                    <label class="label-hard" for="pos-customer">Customer name (optional)</label>
                    <input id="pos-customer" type="text" wire:model="customerName" class="input-hard" autocomplete="off">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="label-hard" for="pos-discount">Discount %</label>
                        <input id="pos-discount" type="number" min="0" max="100" step="1" wire:model="discountPercent" class="input-hard">
                        <p class="mt-1 text-xs">Above {{ config('predictchain.max_discount_percent_without_pin', 10) }}% needs a manager PIN.</p>
                    </div>
                    <div>
                        <label class="label-hard" for="pos-pin">Manager PIN</label>
                        <input id="pos-pin" type="password" inputmode="numeric" wire:model="managerPin" class="input-hard" autocomplete="off">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="label-hard" for="pos-pay-method">Payment</label>
                        <select id="pos-pay-method" wire:model.live="paymentMethod" class="input-hard">
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                        </select>
                    </div>
                    <div>
                        <label class="label-hard" for="pos-pay-amount">Amount (paisa)</label>
                        <input id="pos-pay-amount" type="number" min="0" wire:model="paymentAmountMinor" class="input-hard" placeholder="Leave blank to pay later">
                    </div>
                </div>

                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary flex-1" wire:click="sendToKitchen" wire:loading.attr="disabled">Send to kitchen (F9)</button>
                    <button type="button" class="btn btn-mustard" wire:click="holdTab" wire:loading.attr="disabled">Hold tab (F2)</button>
                    <button type="button" class="btn btn-ghost" wire:click="clearCart">Clear</button>
                </div>
                <p class="text-xs text-predictchain-charcoal/60">Offline? Orders queue on this device and sync when the connection returns — see the sync indicator in the staff header.</p>
            </div>
        </section>
    </div>

    {{-- Held tabs --}}
    <section aria-label="Held tabs">
        <h2 class="font-display text-2xl uppercase">Held tabs</h2>
        @if ($heldTabs->isEmpty())
            <p class="mt-2 text-sm text-predictchain-charcoal/70">No open tabs.</p>
        @else
            <ul class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($heldTabs as $tab)
                    <li class="card-hard p-4">
                        <div class="flex items-center justify-between">
                            <span class="font-display text-xl uppercase">{{ $tab->order_number }}</span>
                            <span class="sticker !py-0.5 !text-xs">{{ $tab->table?->number ?? 'Counter' }}</span>
                        </div>
                        <p class="mt-1 text-sm">{{ $tab->items->count() }} lines · <x-price :amount="$tab->total_minor" /></p>
                        <div class="mt-3 flex gap-2">
                            <button type="button" class="btn btn-primary" wire:click="resumeTab({{ $tab->id }})">Resume</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
