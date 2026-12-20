<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ur' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin — '.config('predictchain.name', 'PredictChain'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @stack('head')
</head>
<body class="bg-predictchain-cream font-sans text-predictchain-charcoal">
<div class="flex min-h-screen">
    <aside class="hidden w-64 shrink-0 flex-col border-r-[3px] border-predictchain-charcoal bg-predictchain-charcoal text-predictchain-cream lg:flex" aria-label="Admin navigation">
        <a href="{{ route('admin.dashboard') }}" class="border-b-[3px] border-predictchain-mustard px-5 py-4">
            <span class="font-display text-2xl uppercase tracking-wide">{{ config('predictchain.name', 'PredictChain') }}</span>
            <span class="block text-xs font-bold uppercase tracking-widest text-predictchain-mustard">Admin panel</span>
        </a>
        <nav class="flex-1 space-y-1 px-3 py-4 text-sm font-bold">
            @php
                $links = [
                    ['admin.dashboard', 'Dashboard', 'Today at a glance'],
                    ['admin.menu', 'Menu', 'Items, categories, combos'],
                    ['admin.image-studio', 'Image Studio', 'Food photography'],
                    ['admin.orders', 'Orders', 'Search, status, refunds'],
                    ['admin.customers', 'Customers', 'Profiles & blocklist'],
                    ['admin.staff', 'Staff', 'Roles, PINs, activity'],
                    ['admin.branches', 'Branches', 'Hours, zones, holidays'],
                    ['admin.promotions', 'Promotions', 'Codes & happy hour'],
                    ['admin.reports.index', 'Reports', 'Sales, tax, shifts'],
                    ['admin.content', 'Site content', 'Banners, pages, SEO'],
                    ['admin.settings', 'Settings', 'Brand, money, printers'],
                ];
            @endphp
            @foreach ($links as [$route, $label, $hint])
                <a href="{{ route($route) }}"
                   @class(['block border-2 px-3 py-2', 'border-predictchain-mustard bg-predictchain-mustard text-predictchain-charcoal' => request()->routeIs($route) || request()->routeIs($route.'.*'), 'border-transparent hover:border-predictchain-mustard/60' => ! request()->routeIs($route)])
                   @if(request()->routeIs($route)) aria-current="page" @endif>
                    <span class="block uppercase tracking-wide">{{ $label }}</span>
                    <span class="block text-xs font-medium opacity-70">{{ $hint }}</span>
                </a>
            @endforeach
        </nav>
        <div class="border-t border-predictchain-cream/20 px-5 py-4 text-xs">
            <p class="font-bold">{{ auth()->user()?->name }}</p>
            <p class="opacity-70">{{ auth()->user()?->email }} · {{ auth()->user()?->role }}</p>
            <form method="POST" action="{{ route('logout') }}" class="mt-3">
                @csrf
                <button type="submit" class="underline underline-offset-2 hover:text-predictchain-mustard">Log out</button>
            </form>
        </div>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
        <header class="flex items-center justify-between gap-3 border-b-[3px] border-predictchain-charcoal bg-predictchain-paper px-4 py-3 lg:hidden">
            <span class="font-display text-xl uppercase">{{ config('predictchain.name', 'PredictChain') }} Admin</span>
            <details class="relative">
                <summary class="btn btn-mustard !min-h-10 !px-3 text-xs">Menu</summary>
                <nav class="absolute right-0 z-50 mt-2 w-64 border-[3px] border-predictchain-charcoal bg-predictchain-paper p-2 shadow-hard">
                    @foreach ($links as [$route, $label, $hint])
                        <a href="{{ route($route) }}" class="block px-3 py-2 text-sm font-bold uppercase hover:bg-predictchain-mustard">{{ $label }}</a>
                    @endforeach
                </nav>
            </details>
        </header>

        <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6">
            @isset($slot)
                {{ $slot }}
            @else
                @yield('content')
            @endisset
        </main>

        <footer class="border-t-[3px] border-predictchain-charcoal bg-predictchain-paper px-6 py-3 text-xs font-bold uppercase tracking-wide">
            PredictChain admin · All money figures in {{ config('predictchain.currency', 'PKR') }} · {{ config('predictchain.timezone', 'Asia/Karachi') }}
        </footer>
    </div>
</div>
@livewireScripts
@stack('scripts')
</body>
</html>
