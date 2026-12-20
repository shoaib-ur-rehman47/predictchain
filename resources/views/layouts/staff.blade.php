<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('predictchain.name') }} — Staff</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-predictchain-cream text-predictchain-charcoal antialiased">
    <header class="border-b-[3px] border-predictchain-charcoal bg-predictchain-charcoal text-predictchain-cream">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3">
            <a href="{{ route('sales.dashboard') }}" class="font-display text-2xl tracking-wide uppercase">
                <span class="bg-predictchain-red px-2 py-0.5">PredictChain</span>
                <span class="ml-2 text-sm font-bold tracking-widest text-predictchain-mustard">STAFF</span>
            </a>
            <nav class="flex items-center gap-4 text-sm font-semibold" aria-label="Staff">
                <a class="hover:text-predictchain-mustard" href="{{ route('pos.index') }}">POS</a>
                <a class="hover:text-predictchain-mustard" href="{{ route('kitchen.index') }}">Kitchen</a>
                <a class="hover:text-predictchain-mustard" href="{{ route('sales.dashboard') }}">Sales</a>
                <span class="text-predictchain-cream/70">{{ auth()->user()?->name }}</span>
            </nav>
        </div>
        <div class="h-2 border-t-[3px] border-predictchain-charcoal bg-predictchain-mustard"></div>
    </header>
    <main class="mx-auto max-w-7xl px-4 py-6">
        @if (session('status'))
            <p class="mb-4 border-2 border-predictchain-charcoal bg-predictchain-mustard px-4 py-3 font-semibold" role="status">{{ session('status') }}</p>
        @endif
        {{ $slot ?? '' }}
        @yield('content')
    </main>
    @livewireScripts
    {{-- POS offline queue: Vite-built entry (see vite.config.js). Loaded
         only on staff pages; queues POS submissions in localStorage
         and syncs them to POST /pos/sync when back online. --}}
    @vite('resources/js/pos-offline.js')
</body>
</html>
