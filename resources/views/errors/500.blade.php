@extends('layouts.app')

@section('title', 'Something went wrong — '.config('predictchain.name'))

@section('content')
<section class="mx-auto max-w-3xl px-4 py-20 text-center">
    <p class="sticker !bg-amber !text-ink">500 · Kitchen fire drill</p>
    <h1 class="mt-6 font-display text-6xl leading-none tracking-wide sm:text-7xl">The grill<br>hiccuped</h1>
    <p class="mx-auto mt-5 max-w-md leading-relaxed">Something broke on our side — not your order, and not your cart. Try again in a minute. If you were in the middle of paying, check the tracking page before paying twice: your order number is the same either way.</p>
    <div class="mt-8 flex flex-wrap justify-center gap-3">
        <a href="{{ route('menu') }}" class="btn btn-primary">Back to the menu</a>
        <a href="{{ route('track') }}" class="btn btn-ghost">Track an order</a>
        <a href="{{ route('contact') }}" class="btn btn-ghost">Tell us what happened</a>
    </div>
</section>
@endsection
