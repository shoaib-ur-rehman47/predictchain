@extends('layouts.app')

@section('title', $item->name . ' — ' . config('predictchain.name'))
@section('description', \Illuminate\Support\Str::limit($item->description ?? $item->name . ' from PredictChain.', 150))
@section('og_title', $item->name . ' — ' . config('predictchain.name'))
@section('og_description', \Illuminate\Support\Str::limit($item->description ?? '', 150))

@section('jsonLd')
    <script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'MenuItem',
    'name' => $item->name,
    'description' => $item->description,
    'offers' => [
        '@type' => 'Offer',
        'price' => $item->base_price_minor / 100,
        'priceCurrency' => config('predictchain.currency', 'PKR'),
    ],
    'nutrition' => $item->nutrition ? [
        '@type' => 'NutritionInformation',
        'calories' => ($item->nutrition['calories'] ?? null) ? $item->nutrition['calories'].' calories' : null,
    ] : null,
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
</script>
@endsection

@section('content')
    @php
        $frames = $item->images->map(fn($img) => $img->getFirstMediaUrl('image'))->filter()->values()->all();
        $first = $frames[0] ?? asset('images/placeholder.svg');
    @endphp

    <section class="mx-auto max-w-7xl px-4 py-10">
        <nav aria-label="Breadcrumb" class="text-sm font-bold">
            <a href="{{ route('menu') }}" class="underline underline-offset-2">Menu</a>
            <span aria-hidden="true"> / </span>
            <a href="{{ route('menu', ['category' => $item->category?->slug]) }}"
                class="underline underline-offset-2">{{ $item->category?->name }}</a>
            <span aria-hidden="true"> / </span>
            <span aria-current="page">{{ $item->name }}</span>
        </nav>

        <div class="mt-6 grid gap-10 lg:grid-cols-2">
            {{-- Interactive visual: drag/tap to rotate through angle shots --}}
            <div>
                <div class="border border-gold/40 shadow-2xl"
                    style="background-color: {{ $item->dominant_color ?: '#c9a35c' }}" x-data="predictchainRotate({{ count($frames) ?: 1 }})"
                    @pointerdown="onPointerDown($event)" @pointerup="onPointerUp($event)">
                    <img :src="['{{ implode("', '", array_map(fn($u) => addslashes($u), $frames)) }}'][index] ??
                    '{{ $first }}'"
                        src="{{ $first }}" alt="{{ $item->name }}" width="800" height="600"
                        fetchpriority="high" class="aspect-4/3 w-full object-cover select-none" draggable="false">
                </div>
                @if (count($frames) > 1)
                    <div class="mt-3 flex items-center justify-between gap-3">
                        <button type="button" @click="prev()" class="btn btn-ghost min-h-11!" aria-label="Previous angle">←
                            Prev</button>
                        <p class="text-xs font-bold tracking-wide uppercase">Drag the photo to spin it — <span
                                x-text="index + 1"></span> of {{ count($frames) }} angles</p>
                        <button type="button" @click="next()" class="btn btn-ghost min-h-11!" aria-label="Next angle">Next
                            →</button>
                    </div>
                    <div class="mt-3 flex gap-2 overflow-x-auto">
                        @foreach ($frames as $i => $url)
                            <button type="button" @click="index = {{ $i }}"
                                class="h-16 w-24 shrink-0 overflow-hidden border border-gold/40"
                                :class="index === {{ $i }} && 'outline-2 outline-amber'"
                                aria-label="Show angle {{ $i + 1 }}">
                                <img src="{{ $url }}" alt="" class="h-full w-full object-cover"
                                    loading="lazy">
                            </button>
                        @endforeach
                    </div>
                @endif
                <p class="mt-3 text-xs leading-relaxed text-muted">Photos are of the real dish, shot in our kitchen. What
                    arrives looks like this — same portion, same build.</p>
            </div>

            <div>
                <div class="flex flex-wrap gap-2">
                    @if ($item->is_vegetarian)
                        <x-badge type="veg">Vegetarian</x-badge>
                    @endif
                    @if ($item->is_spicy)
                        <x-badge type="spicy">Spicy</x-badge>
                    @endif
                    @if ($item->is_featured)
                        <x-badge type="deal">House pick</x-badge>
                    @endif
                </div>
                <h1 class="mt-3 font-display text-4xl tracking-wide sm:text-5xl">{{ $item->name }}</h1>
                @if ($item->description)
                    <p class="mt-3 text-lg leading-relaxed">{{ $item->description }}</p>
                @endif

                <p class="mt-5">
                    <span class="text-xs font-extrabold tracking-wider uppercase">From</span><br>
                    <span class="font-display text-4xl"><x-price :amount="$item->base_price_minor" /></span>
                    @if ($item->variants->isNotEmpty())
                        <span class="text-sm font-bold">· {{ $item->variants->count() }} sizes, from <x-price
                                :amount="$item->variants->min('price_minor')" /></span>
                    @endif
                </p>
                <p class="mt-2 text-sm font-bold">Ready in ~{{ $item->prep_time_minutes }} minutes ·
                    {{ $item->category?->name }}</p>

                <div class="mt-6 flex flex-wrap gap-3">
                    <button type="button" onclick="Livewire.dispatch('open-customizer', {itemId: {{ $item->id }}})"
                        class="btn btn-primary min-h-12!">
                        Customise &amp; add to cart
                    </button>
                    <a href="{{ route('menu') }}" class="btn btn-ghost min-h-12!">Back to menu</a>
                </div>

                <div class="mt-8 grid gap-4 sm:grid-cols-2">
                    <div class="card-hard p-4">
                        <h2 class="font-display text-lg tracking-wide">Nutrition</h2>
                        @if ($item->nutrition)
                            <dl class="mt-2 space-y-1 text-sm">
                                @foreach (['calories' => 'Calories', 'protein_g' => 'Protein', 'carbs_g' => 'Carbs', 'fat_g' => 'Fat'] as $key => $label)
                                    @if (isset($item->nutrition[$key]))
                                        <div class="flex justify-between">
                                            <dt>{{ $label }}</dt>
                                            <dd class="font-bold">
                                                {{ $item->nutrition[$key] }}{{ $key === 'calories' ? ' kcal' : ' g' }}
                                            </dd>
                                        </div>
                                    @endif
                                @endforeach
                            </dl>
                        @else
                            <p class="mt-2 text-sm text-muted">Nutrition for this dish is being verified by the kitchen. Ask
                                at the counter if it matters for you today.</p>
                        @endif
                    </div>
                    <div class="card-hard p-4">
                        <h2 class="font-display text-lg tracking-wide">Allergens</h2>
                        @if ($item->allergens !== [])
                            <p class="mt-2 text-sm leading-relaxed">Contains:
                                <strong>{{ implode(', ', $item->allergens) }}</strong></p>
                        @else
                            <p class="mt-2 text-sm leading-relaxed">No major allergens declared for this dish. Tell us about
                                an allergy in the order note and the kitchen will handle it separately.</p>
                        @endif
                        <p class="mt-3 text-xs leading-relaxed text-muted">Our kitchen handles gluten, dairy, nuts and egg
                            in one space, so traces are possible even in dishes without them.</p>
                    </div>
                </div>
            </div>
        </div>

        @if ($related->isNotEmpty())
            <section class="mt-16">
                <x-section-heading kicker="Goes well with" title="More from {{ $item->category?->name }}">
                    Same station, same grill — these are the dishes regulars order alongside this one.
                </x-section-heading>
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($related as $relatedItem)
                        <x-menu-card :item="$relatedItem" />
                    @endforeach
                </div>
            </section>
        @endif
    </section>
@endsection
