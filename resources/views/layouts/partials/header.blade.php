<header class="sticky top-0 z-40 border-b border-gold/40 bg-ink/95 backdrop-blur">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-2 px-3 py-3 sm:gap-4 sm:px-4">
        <a href="{{ route('home') }}" class="shrink-0 font-display text-xl tracking-wide whitespace-nowrap sm:text-2xl" aria-label="PredictChain — home">
            Predict<span class="text-amber">Chain</span>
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
            <div x-data="predictchainNav()" @click.outside="close()" @keydown.escape.window="close()" class="lg:hidden">
                <button type="button" @click="toggle()" :aria-expanded="open.toString()" aria-controls="mobile-nav" :aria-label="open ? 'Close menu' : 'Open menu'" class="btn btn-ghost !min-h-11 !px-3 whitespace-nowrap">
                    <span x-text="open ? 'Close' : 'Menu'">Menu</span>
                </button>
                <div id="mobile-nav" x-show="open" x-cloak x-transition.opacity.duration.150ms class="absolute inset-x-0 top-full max-h-[calc(100dvh-4.5rem)] overflow-y-auto border-b border-gold/40 bg-coal px-3 py-2 shadow-xl sm:px-4">
                    <nav class="flex flex-col divide-y divide-gold/10" aria-label="Mobile">
                        @foreach (['menu' => 'Menu', 'deals' => 'Deals', 'locations' => 'Locations', 'about' => 'About', 'contact' => 'Contact', 'track' => 'Track order'] as $route => $label)
                            <a href="{{ route($route) }}" @click="close()"
                               @class(['px-3 py-2.5 text-sm font-extrabold tracking-wide uppercase transition-colors hover:text-amber', 'text-amber' => request()->routeIs($route) || request()->routeIs($route.'.*')])
                               @if(request()->routeIs($route) || request()->routeIs($route.'.*')) aria-current="page" @endif>{{ $label }}</a>
                        @endforeach
                    </nav>
                    <a href="{{ route('online.checkout') }}" @click="close()" class="btn btn-primary mt-3 w-full min-[400px]:hidden">Order now</a>
                </div>
            </div>
        </div>
    </div>
</header>
