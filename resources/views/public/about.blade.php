@extends('layouts.app')

@section('title', 'About — '.config('predictchain.name'))
@section('description', 'PredictChain started with one grill in Gulshan and a simple rule: cook it like you would eat it yourself. How we work, what we use, and what we will not do.')

@section('content')
<section class="border-b border-gold/40 bg-coal py-10 text-cream">
    <div class="mx-auto max-w-7xl px-4">
        <p class="sticker">Since the first grill</p>
        <h1 class="mt-4 font-display text-4xl tracking-wide sm:text-5xl">One grill. No shortcuts.</h1>
    </div>
</section>

<section class="mx-auto max-w-3xl px-4 py-12">
    <p class="text-lg leading-relaxed">PredictChain started with a single grill in Gulshan Main and a rule the kitchen still works by: cook it like you would eat it yourself. The patties are smashed to order, the broast is brined overnight, and the fries are cut in-house every morning — because the difference between fresh and frozen is the whole business.</p>

    <h2 class="mt-10 font-display text-2xl tracking-wide">What we do</h2>
    <ul class="mt-4 space-y-3 leading-relaxed">
        <li><strong>Charcoal-fired, not deep-fried into submission.</strong> The grill does the flavour work; the fryer finishes the crunch.</li>
        <li><strong>Sauces made in the morning.</strong> Our house sauce, garlic mayo and chilli glaze are mixed daily, in small batches, and thrown out at close.</li>
        <li><strong>Halal, always.</strong> Every meat supplier is halal-certified, and the certificate is on the wall at the counter — ask to see it.</li>
        <li><strong>Prices with the tax in them.</strong> The number on the menu is the number at checkout. Delivery fees are shown before you pay, never after.</li>
    </ul>

    <h2 class="mt-10 font-display text-2xl tracking-wide">What we will not do</h2>
    <ul class="mt-4 space-y-3 leading-relaxed">
        <li>We will not hold food under a heat lamp and call it fresh. If your order waits more than ten minutes at the pass, it is remade.</li>
        <li>We will not sell a combo that costs more than its parts. The saving is printed on the card — check our maths.</li>
        <li>We will not take an online order we cannot make. If the branch is closed or an item runs out, the site says so before you pay.</li>
    </ul>

    <h2 class="mt-10 font-display text-2xl tracking-wide">Come and see the grill</h2>
    <p class="mt-4 leading-relaxed">The kitchen is open to the dining room at Gulshan Main. Watch your burger being smashed, ask the cook anything, and if something is not right, say so at the counter — we fix it on the spot or we refund it.</p>
    <div class="mt-8 flex flex-wrap gap-3">
        <a href="{{ route('locations') }}" class="btn btn-primary">Find a branch</a>
        <a href="{{ route('menu') }}" class="btn btn-mustard">Order now</a>
    </div>
</section>
@endsection
