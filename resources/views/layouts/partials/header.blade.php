<header class="sticky top-0 z-40 border-b border-gold/40 bg-ink/95 backdrop-blur">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-2 px-3 py-3 sm:gap-4 sm:px-4">
        <a href="{{ route('home') }}" class="shrink-0" aria-label="PredictChain — home">
            <img src="{{ asset('images/logo.svg') }}" alt="PredictChain" class="h-10 w-40 sm:h-12 sm:w-48" style="width:10rem;height:2.5rem">
        </a>

        <nav class="hidden items-center gap-1 lg:flex" aria-label="Main">
            @foreach (['menu' => 'Menu', 'deals' => 'Deals', 'locations' => 'Locations', 'about' => 'About', 'contact' => 'Contact'] as $route => $label)
                <a href="{{ route($route) }}"
                   @class(['px-3 py-2 text-sm font-extrabold tracking-wide uppercase transition-colors hover:text-amber', 'text-amber' => request()->routeIs($route) || request()->routeIs($route.'.*')])
                   @if(request()->routeIs($route) || request()->routeIs($route.'.*')) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
            <a href="{{ route('track') }}" class="px-3 py-2 text-sm font-extrabold tracking-wide uppercase transition-colors hover:text-amber">Track order</a>
        </nav>

        <div class="flex shrink-0 items-center gap-2">
            <a href="{{ route('online.checkout') }}" class="btn btn-primary !min-h-10 !px-3 !py-1 text-xs whitespace-nowrap max-[399px]:hidden sm:!min-h-11 sm:!px-5 sm:text-sm">Order now</a>
            {{-- Inline Alpine state: no dependency on the app.js nav helper. --}}
            <div x-data="{ open: false }"
                 @click.window="if (open && !$el.contains($event.target)) open = false"
                 @keydown.escape.window="open = false"
                 class="lg:hidden">
                <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-controls="mobile-nav" :aria-label="open ? 'Close menu' : 'Open menu'" class="btn btn-ghost !min-h-11 !px-3 whitespace-nowrap">
                    <span class="relative block h-3.5 w-5" aria-hidden="true">
                        <span class="absolute top-0 left-0 h-0.5 w-full rounded bg-current transition-all duration-300 ease-in-out" :class="open ? 'translate-y-1.5 rotate-45' : ''"></span>
                        <span class="absolute top-1.5 left-0 h-0.5 w-full rounded bg-current transition-all duration-300 ease-in-out" :class="open ? 'scale-x-0 opacity-0' : ''"></span>
                        <span class="absolute top-3 left-0 h-0.5 w-full rounded bg-current transition-all duration-300 ease-in-out" :class="open ? '-translate-y-1.5 -rotate-45' : ''"></span>
                    </span>
                    <span x-text="open ? 'Close' : 'Menu'">Menu</span>
                </button>
                <div id="mobile-nav" x-show="open" x-cloak
                     x-transition:enter="transition duration-300 ease-out"
                     x-transition:enter-start="-translate-y-2 opacity-0"
                     x-transition:enter-end="translate-y-0 opacity-100"
                     x-transition:leave="transition duration-200 ease-in"
                     x-transition:leave-start="translate-y-0 opacity-100"
                     x-transition:leave-end="-translate-y-2 opacity-0"
                     class="absolute inset-x-0 top-full max-h-[calc(100dvh-4.5rem)] overflow-y-auto border-b border-gold/40 bg-coal px-3 py-2 shadow-xl sm:px-4">
                    <nav class="flex flex-col divide-y divide-gold/10" aria-label="Mobile">
                        @foreach (['menu' => 'Menu', 'deals' => 'Deals', 'locations' => 'Locations', 'about' => 'About', 'contact' => 'Contact', 'track' => 'Track order'] as $route => $label)
                            <a href="{{ route($route) }}" @click="open = false" style="transition-delay: {{ $loop->index * 30 }}ms"
                               :class="open ? 'translate-x-0 opacity-100' : '-translate-x-2 opacity-0'"
                               @class(['px-3 py-2.5 text-sm font-extrabold tracking-wide uppercase transition-all duration-300 hover:text-amber', 'text-amber' => request()->routeIs($route) || request()->routeIs($route.'.*')])
                               @if(request()->routeIs($route) || request()->routeIs($route.'.*')) aria-current="page" @endif>{{ $label }}</a>
                        @endforeach
                    </nav>
                    <a href="{{ route('online.checkout') }}" @click="open = false" class="btn btn-primary mt-3 w-full min-[400px]:hidden">Order now</a>
                </div>
            </div>
        </div>
    </div>
</header>
