<div>
    {{-- Floating cart button, always visible --}}
    <button type="button" id="cart-button" wire:click="openDrawer" aria-label="Open your cart, {{ $this->lines ? count($this->lines).' items' : 'empty' }}"
            class="btn btn-primary fixed right-4 bottom-4 z-40 !rounded-none">
        Cart
        <span class="bg-amber px-2 py-0.5 font-display text-base text-ink" aria-live="polite">{{ array_sum(array_column($this->lines, 'qty')) }}</span>
    </button>

    @if ($open)
        <div class="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-label="Your cart">
            <button type="button" wire:click="closeDrawer" class="absolute inset-0 cursor-default bg-ink/70" aria-label="Close cart"></button>

            <aside class="absolute top-0 right-0 flex h-full w-full max-w-md flex-col border-l border-gold/40 bg-surface">
                <div class="flex items-center justify-between border-b border-gold/40 bg-amber px-5 py-4 text-ink">
                    <h2 class="font-display text-2xl tracking-wide">Your cart</h2>
                    <button type="button" wire:click="closeDrawer" class="btn btn-ghost !min-h-11 !px-3" aria-label="Close cart">✕</button>
                </div>

                <div class="flex gap-2 px-5 pt-4" role="group" aria-label="Delivery or pickup">
                    @foreach (['delivery' => 'Delivery', 'pickup' => 'Pickup'] as $value => $label)
                        <button type="button" wire:click="$set('fulfillment', '{{ $value }}')" aria-pressed="{{ $fulfillment === $value ? 'true' : 'false' }}"
                                class="chip flex-1 justify-center !min-h-11 @if($fulfillment === $value) is-active @endif">{{ $label }}</button>
                    @endforeach
                </div>

                <div class="flex-1 overflow-y-auto px-5 py-4">
                    @if ($this->lines === [])
                        <x-empty-state title="Your cart is empty" action-label="Browse the menu" :action-url="route('menu')">
                            <p>The grill is hot. Burgers, broast, loaded fries — pick your fighter.</p>
                        </x-empty-state>
                    @else
                        <ul class="space-y-4">
                            @foreach ($this->lines as $line)
                                <li class="card-hard p-3">
                                    <div class="flex items-start justify-between gap-3">
                                        <div>
                                            <p class="font-display text-lg leading-tight tracking-wide">{{ $line['item']->name }}</p>
                                            @if ($line['variant']) <p class="text-xs font-bold uppercase">{{ $line['variant']->name }}</p> @endif
                                            @foreach ($line['addons'] as $addon)
                                                <p class="text-xs text-muted">+ {{ $addon->name }} (<x-price :amount="$addon->price_minor" />)</p>
                                            @endforeach
                                            @if ($line['removed'] !== []) <p class="text-xs text-muted">No {{ implode(', ', $line['removed']) }}</p> @endif
                                            @if ($line['note']) <p class="text-xs italic">“{{ $line['note'] }}”</p> @endif
                                        </div>
                                        <p class="font-display text-lg whitespace-nowrap"><x-price :amount="$line['line_total_minor']" /></p>
                                    </div>
                                    <div class="mt-3 flex items-center gap-2">
                                        <button type="button" wire:click="updateQty('{{ $line['key'] }}', {{ $line['qty'] - 1 }})" class="btn btn-ghost !min-h-10 !px-3" aria-label="One less {{ $line['item']->name }}">−</button>
                                        <span class="min-w-8 text-center font-extrabold" aria-live="polite">{{ $line['qty'] }}</span>
                                        <button type="button" wire:click="updateQty('{{ $line['key'] }}', {{ $line['qty'] + 1 }})" class="btn btn-ghost !min-h-10 !px-3" aria-label="One more {{ $line['item']->name }}">+</button>
                                        <button type="button" wire:click="removeLine('{{ $line['key'] }}')" class="ml-auto text-xs font-extrabold tracking-wide uppercase underline underline-offset-2">Remove</button>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                @if ($this->lines !== [])
                    <div class="border-t border-gold/40 px-5 py-4">
                        <form wire:submit.prevent="applyPromo" class="flex gap-2">
                            <label class="sr-only" for="promo-code">Promo code</label>
                            <input id="promo-code" type="text" wire:model="promoCode" placeholder="Promo code" class="input-hard flex-1 uppercase" autocomplete="off">
                            <button type="submit" class="btn btn-ghost">Apply</button>
                        </form>
                        @if ($promoError) <p class="mt-2 text-sm font-bold text-chilli-bright" role="alert">{{ $promoError }}</p> @endif
                        @if (session('predictchain.promo_code'))
                            <p class="mt-2 text-sm font-bold">Code {{ session('predictchain.promo_code') }} applied.
                                <button type="button" wire:click="removePromo" class="underline underline-offset-2">Remove</button>
                            </p>
                        @endif

                        @php $totals = $this->pricing; @endphp
                        <dl class="mt-4 space-y-1 text-sm" aria-live="polite">
                            <div class="flex justify-between"><dt>Subtotal</dt><dd class="font-bold"><x-price :amount="$totals['subtotal_minor']" /></dd></div>
                            @if ($totals['discount_minor'] > 0)
                                <div class="flex justify-between text-leaf-bright"><dt>Discount</dt><dd class="font-bold">−<x-price :amount="$totals['discount_minor']" /></dd></div>
                            @endif
                            @if ($totals['service_charge_minor'] > 0)
                                <div class="flex justify-between"><dt>Service charge</dt><dd class="font-bold"><x-price :amount="$totals['service_charge_minor']" /></dd></div>
                            @endif
                            <div class="flex justify-between"><dt>Sales tax</dt><dd class="font-bold"><x-price :amount="$totals['tax_minor']" /></dd></div>
                            @if ($fulfillment === 'delivery')
                                <div class="flex justify-between"><dt>Delivery fee</dt><dd class="font-bold">@if($totals['delivery_fee_minor'] === 0) Free @else <x-price :amount="$totals['delivery_fee_minor']" /> @endif</dd></div>
                            @endif
                            <div class="flex justify-between border-t-2 border-gold/40 pt-2 font-display text-xl"><dt>Total</dt><dd><x-price :amount="$totals['total_minor']" /></dd></div>
                        </dl>

                        <a href="{{ route('online.checkout') }}" class="btn btn-primary mt-4 w-full">Checkout — <x-price :amount="$totals['total_minor']" /></a>
                        <p class="mt-2 text-center text-xs text-muted">Prices are recalculated on our server at checkout. Tax included in the total.</p>
                    </div>
                @endif
            </aside>
        </div>
    @endif
</div>
