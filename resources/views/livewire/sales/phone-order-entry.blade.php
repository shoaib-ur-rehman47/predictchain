<section class="card-hard p-5" aria-label="Phone order entry">
    <h2 class="font-display text-2xl uppercase">Phone order</h2>

    @if ($submittedOrderNumber)
        <p class="mt-3 border-[3px] border-predictchain-charcoal bg-predictchain-mustard px-4 py-3 font-bold" role="status">Phone order {{ $submittedOrderNumber }} created.</p>
    @endif
    @if ($error)<p class="mt-3 border-[3px] border-predictchain-red bg-predictchain-red/10 px-4 py-3 font-bold" role="alert">{{ $error }}</p>@endif

    <div class="mt-3 space-y-3">
        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="label-hard" for="phone-number">Customer phone</label>
                <input id="phone-number" type="tel" wire:model="customerPhone" class="input-hard" placeholder="03XX-XXXXXXX">
            </div>
            <div class="flex items-end">
                <button type="button" class="btn btn-ghost w-full" wire:click="lookupCustomer">Look up</button>
            </div>
        </div>
        <div>
            <label class="label-hard" for="phone-name">Customer name</label>
            <input id="phone-name" type="text" wire:model="customerName" class="input-hard">
            @error('customerName')<p class="mt-1 text-sm font-bold text-predictchain-red">{{ $message }}</p>@enderror
        </div>
        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="label-hard" for="phone-fulfillment">Fulfillment</label>
                <select id="phone-fulfillment" wire:model.live="fulfillment" class="input-hard">
                    <option value="delivery">Delivery</option>
                    <option value="pickup">Pickup</option>
                </select>
            </div>
            <div>
                <label class="label-hard" for="phone-address">Delivery address</label>
                <input id="phone-address" type="text" wire:model="deliveryAddress" class="input-hard">
            </div>
        </div>
        <div>
            <label class="label-hard" for="phone-search">Add items</label>
            <input id="phone-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Search the menu…" class="input-hard">
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach ($items as $item)
                <button type="button" class="chip" wire:click="addItem({{ $item->id }})">{{ $item->name }} · <x-price :amount="$item->base_price_minor" /></button>
            @endforeach
        </div>

        <ul class="divide-y divide-predictchain-charcoal/10">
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
                <li class="py-3 text-sm text-predictchain-charcoal/70">No items yet.</li>
            @endforelse
        </ul>
        <p class="flex justify-between border-t-[3px] border-predictchain-charcoal pt-3 font-display text-xl uppercase">
            <span>Subtotal</span><span><x-price :amount="$cartSubtotalMinor" /></span>
        </p>
        <button type="button" class="btn btn-primary w-full" wire:click="submit" wire:loading.attr="disabled">Create phone order</button>
    </div>
</section>
