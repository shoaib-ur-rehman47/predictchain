@extends('layouts.app')

@section('title', 'Page not found — '.config('predictchain.name'))

@section('content')
<section class="mx-auto max-w-3xl px-4 py-20 text-center">
    <p class="sticker">404 · Wrong turn</p>
    <h1 class="mt-6 font-display text-6xl leading-none tracking-wide sm:text-7xl">This page<br>is off the menu</h1>
    <p class="mx-auto mt-5 max-w-md leading-relaxed">The link you followed does not exist any more — the dish was renamed, or the address was typed wrong. The menu below is still hot.</p>
    <div class="mt-8 flex flex-wrap justify-center gap-3">
        <a href="{{ route('menu') }}" class="btn btn-primary">Back to the menu</a>
        <a href="{{ route('home') }}" class="btn btn-ghost">Home</a>
        <a href="{{ route('track') }}" class="btn btn-ghost">Track an order</a>
    </div>
</section>
@endsection
