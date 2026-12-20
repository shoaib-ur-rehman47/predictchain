@extends('layouts.app')

@section('title', config('predictchain.name').' — Charcoal-fired burgers, broast & loaded fries in Karachi')
@section('description', 'PredictChain Gulshan Main: smashed burgers, crispy broast, loaded fries. Order online for delivery or pickup — hot in 20 minutes, tax included, no surprises at checkout.')

@section('jsonLd')
<script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'Restaurant',
    'name' => config('predictchain.name'),
    'servesCuisine' => ['Fast Food', 'Burgers', 'Broast'],
    'priceRange' => 'Rs 120 - Rs 1,299',
    'acceptsReservations' => false,
    'url' => url('/'),
    'telephone' => $branches->first()?->phone,
    'address' => $branches->first() ? [
        '@type' => 'PostalAddress',
        'streetAddress' => $branches->first()->address,
        'addressLocality' => $branches->first()->city,
        'addressCountry' => 'PK',
    ] : null,
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
</script>
@endsection

@section('content')
@php
    $hero = $featured->first();
    $heroImage = $hero?->images->where('status', 'approved')->sortBy('angle')->first();
    $heroUrl = $heroImage?->getFirstMediaUrl('image') ?: asset('images/placeholder.svg');
@endphp

{{-- Hero: headline left, large round dish photo right --}}
<section class="border-b border-gold/40 bg-ink">
    <div class="mx-auto grid max-w-7xl items-center gap-12 px-4 py-14 md:grid-cols-2 md:py-20">
        <div>
            <p class="flex items-center gap-3 text-xs font-extrabold tracking-[0.25em] text-amber uppercase"><span class="h-px w-10 bg-amber" aria-hidden="true"></span>Gulshan Main · Open till late</p>
            <h1 class="mt-6 font-display text-[clamp(2.75rem,7vw,5rem)] leading-[1.05]">
                Smashed. Sauced.<br><span class="text-amber">In your hands</span><br>in 20 minutes.
            </h1>
            <p class="mt-5 max-w-md text-lg leading-relaxed text-muted">Charcoal-fired patties, broast brined overnight, fries cut in-house every morning. No frozen patties, no mystery sauce — the recipe is on the wall, the grill is in the window.</p>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('menu') }}" class="btn btn-primary">Order now</a>
                <a href="{{ route('locations') }}" class="btn btn-ghost">Find a branch</a>
            </div>
            <p class="mt-6 text-sm font-bold tracking-wide text-muted uppercase">Delivery across Gulshan &amp; surroundings · Pickup in 15 min · Cash, card, JazzCash, Easypaisa</p>
            <div class="mt-8 flex flex-wrap gap-x-8 gap-y-4 border-t border-gold/40 pt-6">
                <div>
                    <p class="font-display text-xl text-amber">Charcoal-fired</p>
                    <p class="mt-1 text-xs font-bold tracking-wider text-muted uppercase">Smashed to order</p>
                </div>
                <div>
                    <p class="font-display text-xl text-amber">Brined overnight</p>
                    <p class="mt-1 text-xs font-bold tracking-wider text-muted uppercase">Crispy broast</p>
                </div>
                <div>
                    <p class="font-display text-xl text-amber">Cut daily</p>
                    <p class="mt-1 text-xs font-bold tracking-wider text-muted uppercase">Fries, in-house</p>
                </div>
            </div>
        </div>
        <div class="relative mx-auto w-full max-w-md md:max-w-lg">
            <figure class="overflow-hidden rounded-full shadow-2xl ring-1 ring-gold/40">
                <img src="{{ $heroUrl }}" alt="{{ $hero ? $hero->name.' — our house pick' : 'PredictChain house burger' }}"
                     width="900" height="900" fetchpriority="high" decoding="async"
                     class="aspect-square w-full object-cover">
            </figure>
            <p class="absolute right-0 bottom-16 flex h-24 w-24 flex-col items-center justify-center rounded-full border border-gold/40 bg-coal text-center shadow-xl">
                <span class="font-display text-base leading-tight text-amber">House<br>pick</span>
                <span class="mt-1 text-[0.65rem] font-bold tracking-wider text-muted uppercase">{{ $hero?->prep_time_minutes ?? 15 }} min</span>
            </p>
            @if ($hero)
                <figcaption class="mt-8 flex items-center justify-between gap-3 rounded-2xl border border-gold/40 bg-surface px-5 py-4 shadow-xl">
                    <span class="font-display text-xl">{{ $hero->name }}</span>
                    <span class="price-tag"><x-price :amount="$hero->base_price_minor" /></span>
                </figcaption>
            @endif
        </div>
    </div>
</section>

{{-- Thin gold-rule marquee band --}}
<div class="overflow-hidden border-b border-gold/40 bg-coal py-4" aria-hidden="true">
    <div class="marquee-track flex w-max gap-8 font-display text-lg whitespace-nowrap text-cream/80">
        @for ($i = 0; $i < 2; $i++)
            <span>Charcoal-fired</span><span class="text-amber">✦</span>
            <span>Smashed to order</span><span class="text-amber">✦</span>
            <span>Broast brined overnight</span><span class="text-amber">✦</span>
            <span>Fries cut daily</span><span class="text-amber">✦</span>
            <span>Hot in 20 minutes</span><span class="text-amber">✦</span>
        @endfor
    </div>
</div>

{{-- Signature Collection: real featured items --}}
<section class="mx-auto max-w-7xl px-4 py-16 md:py-20">
    <div class="mb-10 text-center">
        <p class="text-xs font-extrabold tracking-[0.25em] text-amber uppercase">— Chef's favourites —</p>
        <h2 class="mt-3 font-display text-4xl sm:text-5xl">Signature <span class="text-amber">Collection</span></h2>
        <p class="mx-auto mt-3 max-w-xl leading-relaxed text-muted">Handpicked favourites from our menu, crafted with passion and made to leave a lasting impression.</p>
    </div>
    @if ($featured->isEmpty())
        <x-empty-state title="The grill is warming up" action-label="See the full menu" :action-url="route('menu')">
            <p>Our house picks are being plated. The full menu is already live — go and have a look.</p>
        </x-empty-state>
    @else
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($featured as $item)
                <x-menu-card :item="$item" />
            @endforeach
        </div>
    @endif
    <div class="mt-10 text-center">
        <a href="{{ route('menu') }}" class="btn btn-ghost">View full menu →</a>
    </div>
</section>

{{-- Our Story: real copy, real counts --}}
<section class="border-y border-gold/40 bg-coal py-16 md:py-20">
    <div class="mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-2 lg:items-center">
        <div>
            <p class="flex items-center gap-3 text-xs font-extrabold tracking-[0.25em] text-amber uppercase"><span class="h-px w-10 bg-amber" aria-hidden="true"></span>Our story</p>
            <h2 class="mt-4 font-display text-4xl sm:text-5xl">Passion in <span class="text-amber">every plate</span></h2>
            <p class="mt-5 text-lg leading-relaxed text-muted">PredictChain started with a single grill in Gulshan Main and a rule the kitchen still works by: cook it like you would eat it yourself. The patties are smashed to order, the broast is brined overnight, and the fries are cut in-house every morning — because the difference between fresh and frozen is the whole business.</p>
            <ul class="mt-6 space-y-3 leading-relaxed">
                <li><strong class="text-cream">Charcoal-fired, not deep-fried into submission.</strong> <span class="text-muted">The grill does the flavour work; the fryer finishes the crunch.</span></li>
                <li><strong class="text-cream">Sauces made in the morning.</strong> <span class="text-muted">Our house sauce, garlic mayo and chilli glaze are mixed daily, in small batches, and thrown out at close.</span></li>
                <li><strong class="text-cream">Halal, always.</strong> <span class="text-muted">Every meat supplier is halal-certified, and the certificate is on the wall at the counter — ask to see it.</span></li>
            </ul>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('locations') }}" class="btn btn-primary">Find a branch</a>
                <a href="{{ route('menu') }}" class="btn btn-ghost">Order now</a>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div class="rounded-2xl border border-gold/40 bg-surface p-6 text-center shadow-xl">
                <p class="font-display text-5xl text-amber">{{ $categories->count() }}</p>
                <p class="mt-2 text-xs font-extrabold tracking-wider text-muted uppercase">Menu categories</p>
            </div>
            <div class="rounded-2xl border border-gold/40 bg-surface p-6 text-center shadow-xl">
                <p class="font-display text-5xl text-amber">{{ $featured->count() }}</p>
                <p class="mt-2 text-xs font-extrabold tracking-wider text-muted uppercase">House picks</p>
            </div>
            <div class="rounded-2xl border border-gold/40 bg-surface p-6 text-center shadow-xl">
                <p class="font-display text-5xl text-amber">{{ $branches->count() }}</p>
                <p class="mt-2 text-xs font-extrabold tracking-wider text-muted uppercase">Branches</p>
            </div>
            <div class="rounded-2xl border border-gold/40 bg-surface p-6 text-center shadow-xl">
                <p class="font-display text-5xl text-amber">{{ $combos->count() }}</p>
                <p class="mt-2 text-xs font-extrabold tracking-wider text-muted uppercase">Featured combos</p>
            </div>
        </div>
    </div>
</section>

{{-- Deals strip --}}
@if ($combos->isNotEmpty())
<section class="mx-auto max-w-7xl px-4 py-16">
    <x-section-heading kicker="Feed the table" title="Combos that actually save you money">
        Built for two, four, or the whole mohalla. Every combo is priced below its parts — check the maths on the card.
    </x-section-heading>
    <div class="grid gap-6 md:grid-cols-3">
        @foreach ($combos as $combo)
            <article class="card-hard card-hard-hover p-5">
                <p class="font-display text-2xl tracking-wide">{{ $combo->name }}</p>
                <p class="mt-2 text-sm leading-relaxed text-muted">{{ $combo->description }}</p>
                <ul class="mt-3 space-y-1 text-sm font-bold">
                    @foreach ($combo->comboItems as $comboItem)
                        <li>{{ $comboItem->quantity }} × {{ $comboItem->item?->name ?? 'Item' }}</li>
                    @endforeach
                </ul>
                <div class="mt-4 flex items-center justify-between">
                    <span class="price-tag"><x-price :amount="$combo->price_minor" /></span>
                    <a href="{{ route('deals') }}" class="text-sm font-extrabold tracking-wide uppercase underline underline-offset-2 hover:text-amber">See all deals →</a>
                </div>
            </article>
        @endforeach
    </div>
</section>
@endif

{{-- Categories --}}
<section class="border-y border-gold/40 bg-coal py-16">
    <div class="mx-auto max-w-7xl px-4">
        <p class="sticker">Pick a craving</p>
        <h2 class="mt-4 font-display text-3xl sm:text-4xl">Start with the category</h2>
        <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($categories as $index => $category)
                <a href="{{ route('menu', ['category' => $category->slug]) }}"
                   class="group flex items-baseline justify-between gap-4 rounded-2xl border border-gold/40 bg-surface p-5 shadow-xl transition-colors duration-200 hover:border-amber hover:bg-amber hover:text-ink @if($index === 1) lg:translate-y-4 @endif">
                    <span class="font-display text-2xl tracking-wide">{{ $category->name }}</span>
                    <span class="text-sm font-bold">Browse →</span>
                </a>
            @endforeach
        </div>
    </div>
</section>

{{-- How ordering works: numbered steps, no icons --}}
<section class="mx-auto max-w-7xl px-4 py-16">
    <div class="grid gap-6 rounded-2xl border border-gold/40 bg-surface p-6 shadow-2xl md:grid-cols-3 md:p-8">
        @foreach ([['01', 'Pick your food', 'Build it your way — size, extra cheese, no onion. The price updates as you go.'], ['02', 'Pay how you like', 'Cash on delivery, card, JazzCash or Easypaisa. Tax is in the total, never added later.'], ['03', 'Track it live', 'Your order number and phone show every step, from grill to gate.']] as [$num, $title, $body])
            <div class="flex gap-4">
                <span class="font-display text-5xl text-amber" aria-hidden="true">{{ $num }}</span>
                <div>
                    <h3 class="font-display text-xl tracking-wide">{{ $title }}</h3>
                    <p class="mt-1 text-sm leading-relaxed text-muted">{{ $body }}</p>
                </div>
            </div>
        @endforeach
    </div>
</section>

{{-- Branches teaser --}}
<section class="border-t border-gold/40 bg-coal py-12">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-6 px-4">
        <div>
            <h2 class="font-display text-3xl">Come and eat with us</h2>
            <p class="mt-2 max-w-xl leading-relaxed text-muted">Dine in at Gulshan Main, or order ahead and skip the queue. Every branch shows live open/closed status on the locations page.</p>
        </div>
        <div class="flex flex-wrap gap-3">
            @foreach ($branches as $branch)
                <span class="rounded-full border border-gold/40 bg-surface px-3 py-2 text-sm font-extrabold">
                    {{ $branch->name }} — {{ $branch->isOpenNow() ? 'Open now' : 'Closed' }}
                </span>
            @endforeach
            <a href="{{ route('locations') }}" class="btn btn-ghost">All branches &amp; hours</a>
        </div>
    </div>
</section>
@endsection
