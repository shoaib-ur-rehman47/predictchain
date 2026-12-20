<div wire:poll.5s="checkIdle" class="space-y-6" x-data @click="$wire.touch()">
    <div class="text-center">
        <h1 class="font-display text-5xl uppercase">Order here</h1>
        <p class="mt-1 text-base text-predictchain-charcoal/70">Tap a dish. Pay at the counter. Your token number is your queue number.</p>
        @if ($orderNumber)
            <div class="card-hard mx-auto mt-4 max-w-md p-6" role="status">
                <p class="sticker">Order {{ $orderNumber }}</p>
                <p class="mt-4 font-display text-6xl uppercase">Token {{ $tokenNumber }}</p>
                <p class="mt-2 text-sm">Watch the counter screen for your token. This screen resets in {{ $idleSeconds }} seconds of no taps.</p>
            </div>
        @endif
    </div>

    @if ($error)<p class="border-[3px] border-predictchain-red bg-predictchain-red/10 px-4 py-3 font-bold" role="alert">{{ $error }}</p>@endif

    <div class="flex flex-wrap justify-center gap-2">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search…" class="input-hard max-w-xs !min-h-14 !text-lg" aria-label="Search menu">
        <button type="button" class="chip !min-h-14 !px-5 !text-base" wire:click="$set('categoryId', null)">All</button>
        @foreach ($categories as $category)
            <button type="button" class="chip !min-h-14 !px-5 !text-base" wire:click="$set('categoryId', {{ $category->id }})">{{ $category->name }}</button>
        @endforeach
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($items as $item)
            <article class="card-hard p-5">
                <h3 class="font-display text-2xl uppercase">{{ $item->name }}</h3>
                <p class="mt-2"><span class="price-tag"><x-price :amount="$item->base_price_minor" /></span></p>
                <div class="mt-4 flex flex-wrap gap-2">
                    @if ($item->variants->isEmpty())
                        <button type="button" class="btn btn-primary min-h-14 flex-1 !text-base" wire:click="addItem({{ $item->id }})">Add</button>
                    @else
                        @foreach ($item->variants as $variant)
                            <button type="button" class="btn btn-primary min-h-14 !text-base" wire:click="addItem({{ $item->id }}, {{ $variant->id }})">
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

    <section class="card-hard mx-auto max-w-2xl p-6" aria-label="Your order">
        <h2 class="font-display text-3xl uppercase">Your order</h2>
        <ul class="mt-3 divide-y divide-predictchain-charcoal/10">
            @forelse ($cart as $key => $line)
                <li class="flex items-center justify-between gap-2 py-3">
                    <span class="text-lg font-bold">{{ $line['name'] }}</span>
                    <span class="flex items-center gap-2">
                        <button type="button" class="btn btn-ghost !min-h-12 !px-3 !text-lg" wire:click="setQty('{{ $key }}', {{ $line['qty'] - 1 }})" aria-label="Decrease quantity">−</button>
                        <span class="w-8 text-center text-lg font-bold">{{ $line['qty'] }}</span>
                        <button type="button" class="btn btn-ghost !min-h-12 !px-3 !text-lg" wire:click="setQty('{{ $key }}', {{ $line['qty'] + 1 }})" aria-label="Increase quantity">+</button>
                        <x-price :amount="$line['unit_price_minor'] * $line['qty']" />
                    </span>
                </li>
            @empty
                <li class="py-4 text-base text-predictchain-charcoal/70">Nothing yet.</li>
            @endforelse
        </ul>
        <p class="mt-3 flex justify-between border-t-[3px] border-predictchain-charcoal pt-3 font-display text-2xl uppercase">
            <span>Total</span><span><x-price :amount="$cartSubtotalMinor" /></span>
        </p>
        <button type="button" class="btn btn-primary mt-5 min-h-14 w-full !text-lg" wire:click="checkout" wire:loading.attr="disabled">Place order — pay at counter</button>
    </section>
</div>
