@extends('layouts.app')

@section('title', 'Terms of service — '.config('predictchain.name'))
@section('description', 'PredictChain terms of service: ordering, payment, delivery areas, pricing and cancellations.')

@section('content')
<section class="mx-auto max-w-3xl px-4 py-12">
    <h1 class="font-display text-4xl tracking-wide sm:text-5xl">Terms of service</h1>
    <p class="mt-2 text-sm font-bold">Last updated: December 2026 · {{ config('predictchain.name') }}, Karachi, Pakistan</p>

    <div class="mt-8 space-y-8 leading-relaxed">
        <section>
            <h2 class="font-display text-2xl tracking-wide">1. Ordering</h2>
            <p class="mt-2">Orders placed on this site are an offer to buy. We accept the order when the branch confirms it — for cash on delivery, when the status changes to “received”; for card and mobile wallets, when payment clears. Prices include sales tax and are shown in Pakistani rupees (PKR). Menu items and prices can change without notice; the price at the moment you place the order is the price you pay.</p>
        </section>
        <section>
            <h2 class="font-display text-2xl tracking-wide">2. Delivery &amp; pickup</h2>
            <p class="mt-2">Delivery is available only inside the delivery zones of the branch you order from, and only above the minimum order shown at checkout. Delivery times are estimates: 20–45 minutes in normal conditions, longer in rain or heavy traffic. Pickup orders are held for 30 minutes after the ready time, then remade only on request. Give us a phone number that works — the rider calls it if your gate is hard to find.</p>
        </section>
        <section>
            <h2 class="font-display text-2xl tracking-wide">3. Payment</h2>
            <p class="mt-2">We accept cash on delivery, debit/credit card via Stripe, JazzCash and Easypaisa. Card and wallet payments are processed by the payment provider; we never see or store your card number. If a payment fails, your order stays saved as “waiting for payment” and you can retry from the confirmation page.</p>
        </section>
        <section>
            <h2 class="font-display text-2xl tracking-wide">4. Cancellation</h2>
            <p class="mt-2">You can cancel an online order free of charge until the kitchen starts preparing it — from the tracking page or by calling the branch. Once preparation has started, the food is made and the order cannot be cancelled. See the refund policy for what happens when food arrives wrong or late.</p>
        </section>
        <section>
            <h2 class="font-display text-2xl tracking-wide">5. Fair use</h2>
            <p class="mt-2">Do not place orders with a false phone number or address, and do not abuse promo codes or the contact form. We may block a number that repeatedly places orders it never collects. The site content, photos and menu are ours — do not reuse them commercially without permission.</p>
        </section>
        <section>
            <h2 class="font-display text-2xl tracking-wide">6. Liability</h2>
            <p class="mt-2">We are responsible for the food we make and the delivery we arrange. We are not responsible for delays caused by weather, traffic, or an address we cannot reach after trying the phone number you gave us. Nothing in these terms limits your rights under Pakistani consumer law.</p>
        </section>
    </div>
</section>
@endsection
