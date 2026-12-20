@extends('layouts.app')

@section('title', 'Branches & opening hours — '.config('predictchain.name'))
@section('description', 'PredictChain branches, addresses, phone numbers and opening hours — with live open/closed status.')

@section('content')
<section class="border-b border-gold/40 bg-coal py-10 text-cream">
    <div class="mx-auto max-w-7xl px-4">
        <p class="sticker">Come hungry</p>
        <h1 class="mt-4 font-display text-4xl tracking-wide sm:text-5xl">Branches &amp; hours</h1>
        <p class="mt-3 max-w-2xl leading-relaxed text-muted">Open/closed status is live — it reads the same opening hours the kitchen works from. Holiday closures show here too.</p>
    </div>
</section>

<section class="mx-auto max-w-7xl px-4 py-12">
    @if ($branches->isEmpty())
        <x-empty-state title="No branches listed yet" action-label="Order online instead" :action-url="route('menu')">
            <p>Our branch list is being set up. Online ordering is live — delivery and pickup both work.</p>
        </x-empty-state>
    @else
        <div class="grid gap-6 lg:grid-cols-2">
            @foreach ($branches as $branch)
                @php $open = $branch->isOpenNow(); @endphp
                <article class="card-hard p-6">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <h2 class="font-display text-2xl tracking-wide">{{ $branch->name }}</h2>
                        <span class="border border-gold/40 px-3 py-1 text-xs font-extrabold tracking-wider uppercase {{ $open ? 'bg-predictchain-leaf text-cream' : 'bg-amber text-ink' }}">
                            {{ $open ? 'Open now' : 'Closed' }}
                        </span>
                    </div>
                    <p class="mt-3 leading-relaxed">{{ $branch->address }}, {{ $branch->city }}</p>
                    @if ($branch->phone)
                        <p class="mt-1 text-sm font-bold">Call: <a href="tel:{{ preg_replace('/[^0-9+]/', '', $branch->phone) }}" class="underline underline-offset-2">{{ $branch->phone }}</a></p>
                    @endif
                    <p class="mt-1 text-sm font-bold">
                        {{ $branch->accepts_delivery ? 'Delivery' : '' }}{{ $branch->accepts_delivery && $branch->accepts_pickup ? ' · ' : '' }}{{ $branch->accepts_pickup ? 'Pickup' : '' }}{{ ($branch->accepts_delivery || $branch->accepts_pickup) && $branch->accepts_dine_in ? ' · ' : '' }}{{ $branch->accepts_dine_in ? 'Dine-in' : '' }}
                    </p>

                    <h3 class="mt-5 font-display text-lg tracking-wide">Opening hours</h3>
                    <dl class="mt-2 space-y-1 text-sm">
                        @foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $dow => $day)
                            @php $hours = $branch->openingHours->firstWhere('day_of_week', $dow + 1 === 7 ? 0 : $dow + 1); @endphp
                            <div class="flex justify-between gap-4">
                                <dt class="{{ now()->dayOfWeek === ($dow + 1 === 7 ? 0 : $dow + 1) ? 'font-extrabold' : '' }}">{{ $day }}{{ now()->dayOfWeek === ($dow + 1 === 7 ? 0 : $dow + 1) ? ' (today)' : '' }}</dt>
                                <dd class="font-bold">
                                    @if ($hours && ! $hours->is_closed)
                                        {{ \Carbon\Carbon::parse($hours->opens_at)->format('g:i A') }} – {{ \Carbon\Carbon::parse($hours->closes_at)->format('g:i A') }}
                                    @else
                                        Closed
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                    @php $holidayToday = $branch->holidays->firstWhere('date', now()->toDateString()); @endphp
                    @if ($holidayToday && $holidayToday->is_closed)
                        <p class="mt-3 border border-gold/40 bg-amber px-3 py-2 text-sm font-bold text-ink">Closed today: {{ $holidayToday->reason ?? 'holiday' }}. Back tomorrow.</p>
                    @endif
                    <div class="mt-5 flex gap-3">
                        <a href="{{ route('menu') }}" class="btn btn-primary !min-h-11">Order from here</a>
                        <a href="{{ route('contact') }}" class="btn btn-ghost !min-h-11">Ask us anything</a>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>
@endsection
