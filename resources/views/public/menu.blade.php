@extends('layouts.app')

@section('title', 'Menu — '.config('predictchain.name'))
@section('description', 'The full PredictChain menu: burgers, broast, loaded fries, wraps and drinks. Search, filter veg or spicy, customise every item and order for delivery or pickup.')

@section('content')
<section class="border-b border-gold/40 bg-coal py-10 text-cream">
    <div class="mx-auto max-w-7xl px-4">
        <p class="sticker">Everything, priced honestly</p>
        <h1 class="mt-4 font-display text-4xl tracking-wide sm:text-5xl">The menu</h1>
        <p class="mt-3 max-w-2xl leading-relaxed text-muted">Every price includes sales tax. Tap a card to customise — size, add-ons, take things off — and the price updates before you commit.</p>
    </div>
</section>

@livewire('public.menu-browser')
@endsection
