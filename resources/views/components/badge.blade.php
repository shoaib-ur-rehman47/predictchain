@props(['type' => 'info'])

@php
    $classes = match ($type) {
        'veg' => 'border-predictchain-leaf bg-surface text-leaf-bright',
        'spicy' => 'border-chilli-bright bg-predictchain-chilli text-cream',
        'deal' => 'border-gold bg-amber text-ink',
        default => 'border-gold/40 bg-surface text-cream',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-block rounded-full border px-2 py-0.5 text-[0.7rem] leading-5 font-extrabold tracking-wider uppercase '.$classes]) }}>{{ $slot }}</span>
