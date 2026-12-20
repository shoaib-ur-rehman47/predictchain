<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if(app()->getLocale() === 'ur') dir="rtl" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('predictchain.name').' — Checkout')</title>
    <meta name="description" content="@yield('description', 'PredictChain checkout — delivery or pickup, cash on delivery, card, JazzCash or Easypaisa.')">
    <meta name="robots" content="noindex, nofollow">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-ink font-sans text-cream antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:bg-amber focus:px-4 focus:py-2 focus:font-extrabold focus:text-ink">Skip to main content</a>

    <header class="border-b border-gold/40 bg-coal">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3">
            <a href="{{ route('home') }}" class="font-display text-2xl tracking-wide" aria-label="PredictChain — home">
                Predict<span class="text-amber">Chain</span>
            </a>
            <a href="{{ route('menu') }}" class="btn btn-ghost !min-h-10 !px-3 !py-1 text-xs">Back to menu</a>
        </div>
        <div class="h-px bg-gold/40"></div>
    </header>

    @if (session('success') || session('notice'))
        <div class="border-b border-gold/40 bg-coal px-4 py-3" role="status">
            <p class="mx-auto max-w-7xl text-sm font-bold"><span class="text-amber" aria-hidden="true">✓ </span>{{ session('success') ?? session('notice') }}</p>
        </div>
    @endif

    <main id="main-content" class="mx-auto max-w-7xl px-4 py-8">
        @yield('content')
    </main>

    <footer class="border-t border-gold/40 bg-coal py-6 text-muted">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 text-sm">
            <p class="font-bold text-cream">PredictChain — hot food, honest prices.</p>
            <p>
                <a class="underline underline-offset-2 hover:text-amber" href="{{ route('terms') }}">Terms</a>
                <span aria-hidden="true"> · </span>
                <a class="underline underline-offset-2 hover:text-amber" href="{{ route('privacy') }}">Privacy</a>
                <span aria-hidden="true"> · </span>
                <a class="underline underline-offset-2 hover:text-amber" href="{{ route('refund') }}">Refunds</a>
            </p>
        </div>
    </footer>

    @livewireScripts
    @stack('scripts')
</body>
</html>
