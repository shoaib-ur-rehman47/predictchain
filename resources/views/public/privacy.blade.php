@extends('layouts.app')

@section('title', 'Privacy policy — '.config('predictchain.name'))
@section('description', 'PredictChain privacy policy: what we collect when you order, why, how long we keep it, and how to ask for your data or its deletion.')

@section('content')
<section class="mx-auto max-w-3xl px-4 py-12">
    <h1 class="font-display text-4xl tracking-wide sm:text-5xl">Privacy policy</h1>
    <p class="mt-2 text-sm font-bold">Last updated: December 2026 · {{ config('predictchain.name') }}, Karachi, Pakistan</p>

    <div class="mt-8 space-y-8 leading-relaxed">
        <section>
            <h2 class="font-display text-2xl tracking-wide">What we collect</h2>
            <p class="mt-2">When you order, we collect your name, phone number, delivery address and order details — the minimum needed to cook, deliver and charge for your food. If you pay by card or wallet, the payment provider handles your payment details; we receive only the payment result, never your card number. The contact form collects what you type into it. We do not collect location unless you tap “use my location” at checkout, and only to check your delivery zone.</p>
        </section>
        <section>
            <h2 class="font-display text-2xl tracking-wide">What we do with it</h2>
            <p class="mt-2">Your details are used to fulfil your order, contact you about it, and — if something goes wrong — to make it right. We use order history to plan the menu and staffing. We do not sell your details, share them with advertisers, or add you to a marketing list. Rider and kitchen staff see only the order details they need for their job.</p>
        </section>
        <section>
            <h2 class="font-display text-2xl tracking-wide">How long we keep it</h2>
            <p class="mt-2">Orders are kept for accounting and tax purposes as required by law, then deleted or anonymised. Contact-form messages are kept for one year. Promo-code usage is kept with the order it belongs to.</p>
        </section>
        <section>
            <h2 class="font-display text-2xl tracking-wide">Your rights</h2>
            <p class="mt-2">You can ask for a copy of the data we hold about your phone number, ask us to correct it, or ask us to delete it (unless tax law requires us to keep an order record). Contact us through the contact form or at the branch, and we will answer within 30 days. Guest orders are tied to a phone number, not an account — keep your order number if you want to track or cancel.</p>
        </section>
        <section>
            <h2 class="font-display text-2xl tracking-wide">Security</h2>
            <p class="mt-2">Payment pages and webhooks are verified with the provider's signatures. Staff access is role-based: a salesperson cannot see other staff's sales, cost prices, or system settings. If you suspect your order details have been misused, tell the branch immediately.</p>
        </section>
    </div>
</section>
@endsection
