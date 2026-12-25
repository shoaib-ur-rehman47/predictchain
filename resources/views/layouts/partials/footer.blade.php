<footer class="border-t border-gold/40 bg-coal text-cream">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 py-12 md:grid-cols-3">
        <div>
            <a href="{{ route('home') }}" aria-label="PredictChain — home">
                <img src="{{ asset('images/logo.svg') }}" alt="PredictChain" class="h-14 w-56" style="width:14rem;height:3.5rem">
            </a>
            <p class="mt-4 max-w-xs text-sm leading-relaxed text-muted">Charcoal-fired burgers, crispy broast and loaded fries. Smashed, sauced, in your hands in 20 minutes — or it is on us to make it right.</p>
        </div>
        <nav aria-label="Footer">
            <p class="font-display text-lg tracking-wide">Find your way</p>
            <ul class="mt-3 space-y-2 text-sm font-bold">
                <li><a class="underline underline-offset-2 transition-colors hover:text-amber" href="{{ route('menu') }}">Menu</a></li>
                <li><a class="underline underline-offset-2 transition-colors hover:text-amber" href="{{ route('deals') }}">Deals &amp; combos</a></li>
                <li><a class="underline underline-offset-2 transition-colors hover:text-amber" href="{{ route('locations') }}">Branches &amp; hours</a></li>
                <li><a class="underline underline-offset-2 transition-colors hover:text-amber" href="{{ route('track') }}">Track your order</a></li>
                <li><a class="underline underline-offset-2 transition-colors hover:text-amber" href="{{ route('contact') }}">Contact</a></li>
            </ul>
        </nav>
        <div>
            <p class="font-display text-lg tracking-wide">The small print</p>
            <ul class="mt-3 space-y-2 text-sm font-bold">
                <li><a class="underline underline-offset-2 transition-colors hover:text-amber" href="{{ route('terms') }}">Terms of service</a></li>
                <li><a class="underline underline-offset-2 transition-colors hover:text-amber" href="{{ route('privacy') }}">Privacy policy</a></li>
                <li><a class="underline underline-offset-2 transition-colors hover:text-amber" href="{{ route('refund') }}">Refund policy</a></li>
            </ul>
            <p class="mt-6 text-sm text-muted">Prices include sales tax. Delivery fee depends on your area — shown before you pay, never after.</p>
        </div>
    </div>
    <div class="border-t border-gold/20 py-4">
        <p class="mx-auto max-w-7xl px-4 text-xs text-muted">© {{ now()->year }} {{ config('predictchain.name') }}. All rights reserved. Prices in {{ config('predictchain.currency', 'PKR') }}.</p>
    </div>
</footer>
