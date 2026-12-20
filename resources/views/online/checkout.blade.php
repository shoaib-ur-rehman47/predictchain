@extends('layouts.guest')

@section('title', 'Checkout — '.config('predictchain.name'))

@section('content')
@php
    $isDelivery = $fulfillment === 'delivery';
@endphp

<div x-data="{ fulfillment: '{{ $fulfillment }}', schedule: 'asap' }">
    <h1 class="font-display text-4xl tracking-wide">Checkout</h1>
    <p class="mt-2 leading-relaxed">Prices are recalculated on our server before your order is placed. What you see here is what you pay.</p>

    @if ($errors->any())
        <div class="mt-6 border border-chilli-bright bg-surface px-4 py-3" role="alert">
            <p class="font-display text-lg tracking-wide">Fix these before we can take your order</p>
            <ul class="mt-2 list-disc pl-5 text-sm font-bold">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('online.checkout.store') }}" class="mt-8 grid gap-8 lg:grid-cols-5">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="latitude" id="checkout-lat" value="{{ old('latitude') }}">
        <input type="hidden" name="longitude" id="checkout-lng" value="{{ old('longitude') }}">

        <div class="lg:col-span-3">
            {{-- Branch + fulfilment --}}
            <section class="card-hard p-5">
                <h2 class="font-display text-xl tracking-wide">1 · Where &amp; how</h2>
                <label class="label-hard mt-4" for="branch">Branch</label>
                <select id="branch" name="branch_id" class="input-hard" required>
                    @foreach ($branches as $b)
                        <option value="{{ $b->id }}" @selected(old('branch_id', $branch->id) == $b->id)>
                            {{ $b->name }} — {{ $b->city }} ({{ $b->isOpenNow() ? 'open now' : 'closed' }})
                        </option>
                    @endforeach
                </select>
                @if (! $branch->isOpenNow())
                    <p class="mt-2 text-sm font-bold text-chilli-bright" role="alert">This branch is closed right now — choose “Schedule for later” below, or pick another branch.</p>
                @endif

                <div class="mt-4 flex gap-2" role="radiogroup" aria-label="Delivery or pickup">
                    <label class="chip flex-1 cursor-pointer justify-center !min-h-11" :class="fulfillment === 'delivery' && 'bg-amber'">
                        <input type="radio" name="fulfillment" value="delivery" class="sr-only" x-model="fulfillment" @checked($isDelivery)> Delivery
                    </label>
                    <label class="chip flex-1 cursor-pointer justify-center !min-h-11" :class="fulfillment === 'pickup' && 'bg-amber'">
                        <input type="radio" name="fulfillment" value="pickup" class="sr-only" x-model="fulfillment" @checked(! $isDelivery)> Pickup
                    </label>
                </div>
            </section>

            {{-- Contact --}}
            <section class="card-hard mt-6 p-5">
                <h2 class="font-display text-xl tracking-wide">2 · Who is this for</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label-hard" for="customer-name">Your name</label>
                        <input id="customer-name" name="customer_name" type="text" required maxlength="100" value="{{ old('customer_name', auth()->user()?->name) }}" class="input-hard" autocomplete="name">
                    </div>
                    <div>
                        <label class="label-hard" for="customer-phone">Mobile number</label>
                        <input id="customer-phone" name="customer_phone" type="tel" required maxlength="20" value="{{ old('customer_phone', auth()->user()?->phone) }}" placeholder="03001234567" class="input-hard" autocomplete="tel">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label-hard" for="customer-email">Email <span class="font-bold normal-case">(optional — for your receipt)</span></label>
                        <input id="customer-email" name="customer_email" type="email" maxlength="150" value="{{ old('customer_email', auth()->user()?->email) }}" class="input-hard" autocomplete="email">
                    </div>
                </div>
            </section>

            {{-- Address, delivery only --}}
            <section class="card-hard mt-6 p-5" x-show="fulfillment === 'delivery'" x-cloak>
                <h2 class="font-display text-xl tracking-wide">3 · Delivery address</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="label-hard" for="address-line">House / street address</label>
                        <input id="address-line" name="address_line" type="text" maxlength="255" value="{{ old('address_line') }}" placeholder="House 12, Street 4" class="input-hard" autocomplete="street-address">
                    </div>
                    <div>
                        <label class="label-hard" for="area">Area</label>
                        <input id="area" name="area" type="text" maxlength="100" value="{{ old('area') }}" placeholder="Gulshan-e-Iqbal, Block 5" class="input-hard">
                    </div>
                    <div>
                        <label class="label-hard" for="city">City</label>
                        <input id="city" name="city" type="text" maxlength="100" value="{{ old('city', 'Karachi') }}" class="input-hard">
                    </div>
                </div>
                <button type="button" class="btn btn-ghost mt-4 !min-h-11"
                        onclick="if (navigator.geolocation) { navigator.geolocation.getCurrentPosition(p => { document.getElementById('checkout-lat').value = p.coords.latitude; document.getElementById('checkout-lng').value = p.coords.longitude; this.textContent = 'Location added — delivery zone checked at checkout'; }, () => { this.textContent = 'Could not read your location — type the address instead'; }); } else { this.textContent = 'Your browser does not share location — type the address instead'; }">
                    Use my location (checks your delivery zone)
                </button>
                <p class="mt-2 text-xs leading-relaxed text-muted">Location is used once, to check whether your spot is inside a delivery zone. It is not stored with your order.</p>
            </section>

            {{-- Schedule --}}
            <section class="card-hard mt-6 p-5">
                <h2 class="font-display text-xl tracking-wide"><span x-show="fulfillment === 'delivery'">4</span><span x-show="fulfillment !== 'delivery'">3</span> · When</h2>
                <div class="mt-4 flex gap-2" role="radiogroup" aria-label="Order timing">
                    <label class="chip flex-1 cursor-pointer justify-center !min-h-11" :class="schedule === 'asap' && 'bg-amber'">
                        <input type="radio" name="scheduled_type" value="asap" class="sr-only" x-model="schedule" checked> As soon as possible
                    </label>
                    <label class="chip flex-1 cursor-pointer justify-center !min-h-11" :class="schedule === 'later' && 'bg-amber'">
                        <input type="radio" name="scheduled_type" value="later" class="sr-only" x-model="schedule"> Schedule for later
                    </label>
                </div>
                <div class="mt-4" x-show="schedule === 'later'" x-cloak>
                    <label class="label-hard" for="scheduled-for">Date &amp; time (within 3 days, inside opening hours)</label>
                    <input id="scheduled-for" name="scheduled_for" type="datetime-local" value="{{ old('scheduled_for') }}" min="{{ now()->format('Y-m-d\TH:i') }}" max="{{ now()->addDays(3)->format('Y-m-d\TH:i') }}" class="input-hard">
                </div>
            </section>

            {{-- Payment --}}
            <section class="card-hard mt-6 p-5">
                <h2 class="font-display text-xl tracking-wide">Payment</h2>
                <div class="mt-4 space-y-2" role="radiogroup" aria-label="Payment method">
                    @foreach (config('payment.methods', ['cod', 'card', 'jazzcash', 'easypaisa']) as $method)
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 border border-gold/40 bg-surface px-3 py-2 has-[:checked]:bg-amber">
                            <input type="radio" name="payment_method" value="{{ $method }}" class="h-5 w-5 accent-amber" @checked(old('payment_method', 'cod') === $method) required>
                            <span class="text-sm font-extrabold tracking-wide uppercase">
                                @switch($method)
                                    @case('cod') Cash on delivery @break
                                    @case('card') Card (Stripe) @break
                                    @case('jazzcash') JazzCash @break
                                    @case('easypaisa') Easypaisa @break
                                    @default {{ $method }}
                                @endswitch
                            </span>
                            @if ($method === 'cod')
                                <span class="ml-auto text-xs font-bold">Pay the rider</span>
                            @endif
                        </label>
                    @endforeach
                </div>
                <div class="mt-4">
                    <label class="label-hard" for="special-note">Anything the kitchen or rider should know?</label>
                    <textarea id="special-note" name="special_note" maxlength="500" rows="2" class="input-hard" placeholder="Gate code, no bell after 10pm, extra napkins…">{{ old('special_note') }}</textarea>
                </div>
                <div class="mt-4">
                    <label class="label-hard" for="promo-code">Promo code <span class="font-bold normal-case">(optional)</span></label>
                    <input id="promo-code" name="promo_code" type="text" maxlength="20" value="{{ old('promo_code', $promotion?->code) }}" class="input-hard uppercase" autocomplete="off">
                </div>
            </section>
        </div>

        {{-- Order summary --}}
        <aside class="lg:col-span-2">
            <div class="card-hard sticky top-24 p-5">
                <h2 class="font-display text-xl tracking-wide">Your order</h2>
                <p class="text-sm font-bold">{{ $branch->name }} · {{ $fulfillment === 'delivery' ? 'Delivery' : 'Pickup' }}</p>
                <ul class="mt-4 space-y-3">
                    @foreach ($lines as $line)
                        <li class="flex justify-between gap-3 text-sm">
                            <span>{{ $line['qty'] }} × {{ $line['item']->name }}
                                @if ($line['variant']) ({{ $line['variant']->name }}) @endif
                                @foreach ($line['addons'] as $addon) <span class="text-muted">+ {{ $addon->name }}</span> @endforeach
                            </span>
                            <span class="font-bold whitespace-nowrap"><x-price :amount="$line['line_total_minor']" /></span>
                        </li>
                    @endforeach
                </ul>
                <dl class="mt-4 space-y-1 border-t-2 border-gold/40 pt-3 text-sm">
                    <div class="flex justify-between"><dt>Subtotal</dt><dd class="font-bold"><x-price :amount="$totals['subtotal_minor']" /></dd></div>
                    @if ($totals['discount_minor'] > 0)
                        <div class="flex justify-between text-leaf-bright"><dt>Discount @if($promotion) ({{ $promotion->code }}) @endif</dt><dd class="font-bold">−<x-price :amount="$totals['discount_minor']" /></dd></div>
                    @endif
                    @if ($totals['service_charge_minor'] > 0)
                        <div class="flex justify-between"><dt>Service charge</dt><dd class="font-bold"><x-price :amount="$totals['service_charge_minor']" /></dd></div>
                    @endif
                    <div class="flex justify-between"><dt>Sales tax</dt><dd class="font-bold"><x-price :amount="$totals['tax_minor']" /></dd></div>
                    @if ($fulfillment === 'delivery')
                        <div class="flex justify-between"><dt>Delivery fee</dt><dd class="font-bold">@if($totals['delivery_fee_minor'] === 0) Free @else <x-price :amount="$totals['delivery_fee_minor']" /> @endif</dd></div>
                    @endif
                    <div class="flex justify-between border-t-2 border-gold/40 pt-2 font-display text-2xl"><dt>Total</dt><dd><x-price :amount="$totals['total_minor']" /></dd></div>
                </dl>
                <button type="submit" class="btn btn-primary mt-5 w-full !min-h-12">Place order — <x-price :amount="$totals['total_minor']" /></button>
                <p class="mt-2 text-center text-xs leading-relaxed text-muted">By placing this order you agree to our <a class="underline" href="{{ route('terms') }}">terms</a> and <a class="underline" href="{{ route('refund') }}">refund policy</a>.</p>
            </div>
        </aside>
    </form>
</div>
@endsection
