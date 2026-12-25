<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if(app()->getLocale() === 'ur') dir="rtl" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('predictchain.name').' — '.config('predictchain.tagline'))</title>
    <meta name="description" content="@yield('description', 'PredictChain — charcoal-fired burgers, crispy broast and loaded fries, delivered hot across Karachi. Order online for delivery or pickup.')">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="canonical" href="@yield('canonical', url()->current())">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('predictchain.name') }}">
    <meta property="og:title" content="@yield('og_title', config('predictchain.name'))">
    <meta property="og:description" content="@yield('og_description', 'Charcoal-fired burgers, crispy broast and loaded fries — delivered hot.')">
    <meta property="og:image" content="@yield('og_image', asset('images/placeholder.svg'))">
    <meta property="og:url" content="@yield('canonical', url()->current())">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @yield('jsonLd')
    @livewireStyles
</head>
<body class="min-h-screen bg-ink font-sans text-cream antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:bg-amber focus:px-4 focus:py-2 focus:font-extrabold focus:text-ink">Skip to main content</a>

    @include('layouts.partials.header')

    @if (session('success') || session('notice'))
        <div class="border-b border-gold/40 bg-coal px-4 py-3" role="status">
            <p class="mx-auto max-w-7xl text-sm font-bold"><span class="text-amber" aria-hidden="true">✓ </span>{{ session('success') ?? session('notice') }}</p>
        </div>
    @endif
    @if (session('payment_error'))
        <div class="border-b border-gold/40 bg-amber px-4 py-3 text-ink" role="alert">
            <p class="mx-auto max-w-7xl text-sm font-bold">{{ session('payment_error') }}</p>
        </div>
    @endif

    <main id="main-content">
        @yield('content')
    </main>

    @include('layouts.partials.footer')

    @livewire('public.cart-drawer')
    @livewire('public.item-customizer')
    @livewireScripts
    @stack('scripts')
</body>
</html>
