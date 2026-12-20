@extends('layouts.app')

@section('title', 'Deals & combos — '.config('predictchain.name'))
@section('description', 'PredictChain deals: family combos, weekday offers and promo codes. Every combo is priced below its parts — the saving is printed on the card.')

@section('content')
<section class="border-b border-gold/40 bg-coal py-10">
    <div class="mx-auto max-w-7xl px-4">
        <p class="sticker">No fine print</p>
        <h1 class="mt-4 font-display text-4xl tracking-wide sm:text-5xl">Deals &amp; combos</h1>
        <p class="mt-3 max-w-2xl leading-relaxed">Combos are priced below their parts — the saving is printed on each card. Promo codes apply at checkout and stack with nothing else, because the combo already did the discounting.</p>
    </div>
</section>

<section class="mx-auto max-w-7xl px-4 py-12">
    <x-section-heading kicker="Feed the table" title="Combos" />
    @if ($combos->isEmpty())
        <x-empty-state title="No combos live right now" action-label="Browse the menu" :action-url="route('menu')">
            <p>Combos rotate with the week. The menu is full — build your own feast from there.</p>
        </x-empty-state>
    @else
        <div class="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($combos as $combo)
                @php $parts = $combo->comboItems->sum(fn ($ci) => ($ci->item?->base_price_minor ?? 0) * $ci->quantity); @endphp
                <article class="card-hard card-hard-hover flex flex-col p-5">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="font-display text-2xl tracking-wide">{{ $combo->name }}</h2>
                        @if ($combo->ends_at)
                            <x-badge type="deal">Ends {{ $combo->ends_at->format('d M') }}</x-badge>
                        @endif
                    </div>
                    <p class="mt-2 flex-1 text-sm leading-relaxed text-muted">{{ $combo->description }}</p>
                    <ul class="mt-3 space-y-1 text-sm font-bold">
                        @foreach ($combo->comboItems as $comboItem)
                            <li>{{ $comboItem->quantity }} × {{ $comboItem->item?->name ?? 'Item' }}</li>
                        @endforeach
                    </ul>
                    <div class="mt-4 flex items-end justify-between gap-3 border-t-2 border-gold/40 pt-4">
                        <div>
                            <span class="price-tag"><x-price :amount="$combo->price_minor" /></span>
                            @if ($parts > $combo->price_minor)
                                <p class="mt-2 text-sm font-bold text-leaf-bright">You save <x-price :amount="$parts - $combo->price_minor" /> vs ordering separately</p>
                            @endif
                        </div>
                        <a href="{{ route('menu') }}" class="btn btn-primary !min-h-11">Order</a>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>

<section class="mx-auto max-w-7xl px-4 pb-16">
    <x-section-heading kicker="Type it at checkout" title="Promo codes" />
    @if ($promotions->isEmpty())
        <x-empty-state title="No promo codes live right now" action-label="See the combos" :action-url="route('deals')">
            <p>Codes come and go with the week. Combos above are the standing saving.</p>
        </x-empty-state>
    @else
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($promotions as $promo)
                <div class="card-hard flex flex-wrap items-center justify-between gap-4 p-5">
                    <div>
                        <p class="font-display text-2xl tracking-widest">{{ $promo->code }}</p>
                        <p class="mt-1 text-sm font-bold">
                            @if ($promo->type === 'percent')
                                {{ $promo->value_minor }}% off
                                @if ($promo->max_discount_minor) (max <x-price :amount="$promo->max_discount_minor" />) @endif
                            @elseif ($promo->type === 'fixed')
                                <x-price :amount="$promo->value_minor" /> off
                            @else
                                Free delivery
                            @endif
                            @if ($promo->minimum_order_minor) · min order <x-price :amount="$promo->minimum_order_minor" /> @endif
                        </p>
                        @if ($promo->ends_at)
                            <p class="text-xs text-muted">Valid until {{ $promo->ends_at->format('d M Y') }}</p>
                        @endif
                    </div>
                    <button type="button" onclick="navigator.clipboard.writeText('{{ $promo->code }}'); this.textContent = 'Copied!';"
                            class="btn btn-mustard !min-h-11">Copy code</button>
                </div>
            @endforeach
        </div>
    @endif
</section>
@endsection
