@extends('layouts.app')

@section('title', 'Refund policy — '.config('predictchain.name'))
@section('description', 'PredictChain refund policy: when we remake, replace or refund your order — and how long refunds take.')

@section('content')
<section class="mx-auto max-w-3xl px-4 py-12">
    <h1 class="font-display text-4xl tracking-wide sm:text-5xl">Refund policy</h1>
    <p class="mt-2 text-sm font-bold">Last updated: December 2026 · {{ config('predictchain.name') }}, Karachi, Pakistan</p>

    <div class="mt-8 space-y-8 leading-relaxed">
        <section>
            <h2 class="font-display text-2xl tracking-wide">Wrong, missing or bad food</h2>
            <p class="mt-2">If your order arrives wrong, incomplete, cold, or not fit to eat, tell us within 2 hours of delivery — call the branch or use the contact form with your order number. We will remake it, replace it, or refund the affected items, your choice. A photo helps us fix the kitchen problem, but it is not required for a refund.</p>
        </section>
        <section>
            <h2 class="font-display text-2xl tracking-wide">Late delivery</h2>
            <p class="mt-2">If delivery takes more than 60 minutes past the estimate on your confirmation (excluding rain or road closures we told you about), the delivery fee is refunded automatically, and you can ask for the food to be remade fresh.</p>
        </section>
        <section>
            <h2 class="font-display text-2xl tracking-wide">Cancelled orders</h2>
            <p class="mt-2">Orders cancelled before the kitchen starts are refunded in full. Cash on delivery orders simply are not charged. Card and wallet payments are refunded to the same card or wallet within 3–7 working days, depending on your bank — the refund is issued by us on the day you cancel, and the bank does the rest.</p>
        </section>
        <section>
            <h2 class="font-display text-2xl tracking-wide">What we cannot refund</h2>
            <p class="mt-2">Food that was made to your exact customisation and delivered as ordered, orders you refused at the door without a reason, and orders where the address or phone number was wrong and we could not reach you after trying. If you disagree with a decision, ask for the branch manager — every refund decision can be reviewed.</p>
        </section>
        <section>
            <h2 class="font-display text-2xl tracking-wide">How to claim</h2>
            <p class="mt-2">Keep your order number. Call the branch, message us from the contact page, or come to the counter. Refunds for card and wallet payments go back to the original payment method; cash orders are refunded in cash at the branch or by JazzCash/Easypaisa transfer, your choice.</p>
        </section>
    </div>
</section>
@endsection
