@extends('layouts.app')

@section('title', 'Track your order — '.config('predictchain.name'))
@section('description', 'Track your PredictChain order live: received, preparing, ready, out for delivery, delivered. You need your order number and the phone number you ordered with.')
@section('jsonLd')
{{-- No JSON-LD here: tracking pages are private and excluded from search. --}}
@endsection

@section('content')
<section class="border-b border-gold/40 bg-coal py-10">
    <div class="mx-auto max-w-7xl px-4">
        <p class="sticker">Live status</p>
        <h1 class="mt-4 font-display text-4xl tracking-wide sm:text-5xl">Track your order</h1>
        <p class="mt-3 max-w-2xl leading-relaxed">Enter your order number and the phone number you ordered with. You can also cancel here — as long as the kitchen has not started cooking.</p>
    </div>
</section>

<section class="mx-auto max-w-7xl px-4 py-12">
    @livewire('public.order-tracker')
</section>
@endsection
