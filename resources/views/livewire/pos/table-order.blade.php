<div class="space-y-6">
    @if ($submittedOrderNumber)
        <div class="card-hard p-6 text-center" role="status">
            <p class="sticker">Order sent</p>
            <h2 class="mt-4 font-display text-3xl uppercase">Order {{ $submittedOrderNumber }}</h2>
            <p class="mt-2 text-sm">The kitchen has it. Pay at the counter when you're done — just quote your table number.</p>
            <button type="button" class="btn btn-primary mt-5" wire:click="$set('submittedOrderNumber', null)">Order more</button>
        </div>
    @endif

    @if ($error)<p class="border-[3px] border-predictchain-red bg-predictchain-red/10 px-4 py-3 font-bold" role="alert">{{ $error }}</p>@endif

    @if ($openTab)
        <p class="card-hard px-4 py-3 text-sm font-bold" role="status">Table {{ $table->number }} already has an open order ({{ $openTab->order_number }}). Your new items will be added as a second ticket for the same table.</p>
    @endif

    <div class="flex flex-wrap gap-2">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search the menu…" class="input-hard max-w-xs" aria-label="Search menu">
        <button type="button" class="chip" wire:click="$set('categoryId', null)">All</button>
        @foreach ($categories as $category)
            <button type="button" class="chip" wire:click="$set('categoryId', {{ $category->id }})">{{ $category->name }}</button>
        @endforeach
    </div>

    <div class="grid gap-3 sm:grid-cols-2">
        @forelse ($items as $item)
            <article class="card-hard p-4">
                <h3 class="font-display text-xl uppercase">{{ $item->name }}</h3>
                @if ($item->description)<p class="mt-1 text-sm text-predictchain-charcoal/80">{{ $item->description }}</p>@endif
                <p class="mt-2"><x-price :amount="$item->base_price_minor" /></p>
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
                Try a different dish name.
            </x-empty-state>
        @endforelse
    </div>

    <section class="card-hard p-5" aria-label="Your order">
        <h2 class="font-display text-2xl uppercase">Your order — Table {{ $table->number }}</h2>
        <ul class="mt-3 divide-y divide-predictchain-charcoal/10">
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
                <li class="py-4 text-sm text-predictchain-charcoal/70">Nothing yet — tap a dish above.</li>
            @endforelse
        </ul>
        <p class="mt-3 flex justify-between border-t-[3px] border-predictchain-charcoal pt-3 font-display text-xl uppercase">
            <span>Total to pay at counter</span><span><x-price :amount="$cartSubtotalMinor" /></span>
        </p>

        <div class="mt-4 space-y-3">
            <div>
                <label class="label-hard" for="table-name">Your name</label>
                <input id="table-name" type="text" wire:model="customerName" class="input-hard" autocomplete="name">
                @error('customerName')<p class="mt-1 text-sm font-bold text-predictchain-red">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label-hard" for="table-phone">Phone (optional, for order updates)</label>
                <input id="table-phone" type="tel" wire:model="customerPhone" class="input-hard" autocomplete="tel">
            </div>
            <div>
                <label class="label-hard" for="table-note">Special note (optional)</label>
                <input id="table-note" type="text" wire:model="specialNote" class="input-hard" placeholder="e.g. no onions">
            </div>
            <button type="button" class="btn btn-primary w-full" wire:click="submitOrder" wire:loading.attr="disabled">Send order to the kitchen</button>
        </div>
    </section>
</div>
