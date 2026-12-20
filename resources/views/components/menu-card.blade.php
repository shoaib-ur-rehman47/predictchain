@props(['item', 'quickAdd' => false])

@php
    $image = $item->images->where('status', 'approved')->sortBy('angle')->first();
    $imageUrl = $image?->getFirstMediaUrl('image') ?: asset('images/placeholder.svg');
    $dominant = $item->dominant_color ?: '#c9a35c';
@endphp

<article class="card-hard card-hard-hover flex flex-col overflow-hidden" aria-labelledby="item-{{ $item->id }}-name">
    <a href="{{ route('menu.item', $item->slug) }}" class="block focus:outline-none" tabindex="-1" aria-hidden="true">
        <div class="relative aspect-[4/3] overflow-hidden border-b border-gold/40" style="background-color: {{ $dominant }}">
            <img src="{{ $imageUrl }}" alt="{{ $item->name }} — {{ $item->description ? \Illuminate\Support\Str::limit($item->description, 80) : 'PredictChain menu item' }}"
                 width="600" height="450" loading="lazy" decoding="async"
                 class="h-full w-full object-cover">
            <span class="price-tag absolute top-3 left-3"><x-price :amount="$item->base_price_minor" /></span>
            <span class="absolute top-3 right-3 flex gap-1">
                @if ($item->is_vegetarian) <x-badge type="veg">Veg</x-badge> @endif
                @if ($item->is_spicy) <x-badge type="spicy">Spicy</x-badge> @endif
                @if ($item->is_featured) <x-badge type="deal">House pick</x-badge> @endif
            </span>
        </div>
    </a>

    <div class="flex flex-1 flex-col p-4">
        <h3 id="item-{{ $item->id }}-name" class="font-display text-xl leading-tight tracking-wide">
            <a href="{{ route('menu.item', $item->slug) }}" class="hover:underline">{{ $item->name }}</a>
        </h3>
        @if ($item->description)
            <p class="mt-1 line-clamp-2 flex-1 text-sm leading-relaxed text-muted">{{ $item->description }}</p>
        @endif
        <p class="mt-2 text-xs font-bold tracking-wide text-muted uppercase">
            {{ $item->category?->name }} · ready in ~{{ $item->prep_time_minutes }} min
        </p>
        <div class="mt-4 flex items-center justify-between gap-2">
            <span class="font-display text-2xl"><x-price :amount="$item->base_price_minor" /></span>
            @if ($quickAdd)
                <button type="button" wire:click="quickAdd({{ $item->id }})" wire:loading.attr="disabled"
                        class="btn btn-primary !min-h-11" aria-label="Add {{ $item->name }} to cart">
                    Add <span aria-hidden="true">+</span>
                </button>
            @else
                <button type="button" onclick="Livewire.dispatch('open-customizer', {itemId: {{ $item->id }}})"
                        class="btn btn-primary !min-h-11" aria-label="Customise and add {{ $item->name }} to cart">
                    Customise
                </button>
            @endif
        </div>
    </div>
</article>
