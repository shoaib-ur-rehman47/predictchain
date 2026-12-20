<header class="sticky top-0 z-40 border-b border-gold/40 bg-ink/95 backdrop-blur">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3">
        <a href="{{ route('home') }}" class="font-display text-2xl tracking-wide" aria-label="PredictChain — home">
            Predict<span class="text-amber">Chain</span>
        </a>

        <nav class="hidden items-center gap-1 md:flex" aria-label="Main">
            @foreach (['menu' => 'Menu', 'deals' => 'Deals', 'locations' => 'Locations', 'about' => 'About', 'contact' => 'Contact'] as $route => $label)
                <a href="{{ route($route) }}"
                   @class(['px-3 py-2 text-sm font-extrabold tracking-wide uppercase transition-colors hover:text-amber', 'text-amber' => request()->routeIs($route) || request()->routeIs($route.'.*')])
                   @if(request()->routeIs($route) || request()->routeIs($route.'.*')) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
            <a href="{{ route('track') }}" class="px-3 py-2 text-sm font-extrabold tracking-wide uppercase transition-colors hover:text-amber">Track order</a>
        </nav>

        <div class="flex items-center gap-2">
            <a href="{{ route('online.checkout') }}" class="btn btn-primary !min-h-10 !px-3 !py-1 text-xs sm:!min-h-11 sm:!px-5 sm:text-sm">Order now</a>
            <div x-data="predictchainNav()" class="md:hidden">
                <button type="button" @click="toggle()" :aria-expanded="open.toString()" aria-controls="mobile-nav" aria-label="Open menu" class="btn btn-ghost !min-h-11 !px-3">Menu</button>
                <div id="mobile-nav" x-show="open" x-cloak class="absolute inset-x-0 top-full border-b border-gold/40 bg-coal px-4 py-4">
                    <nav class="flex flex-col gap-1" aria-label="Mobile">
                        @foreach (['menu' => 'Menu', 'deals' => 'Deals', 'locations' => 'Locations', 'about' => 'About', 'contact' => 'Contact', 'track' => 'Track order'] as $route => $label)
                            <a href="{{ route($route) }}" @click="close()" class="border border-transparent px-3 py-3 text-base font-extrabold uppercase transition-colors hover:text-amber">{{ $label }}</a>
                        @endforeach
                    </nav>
                </div>
            </div>
        </div>
    </div>
</header>
