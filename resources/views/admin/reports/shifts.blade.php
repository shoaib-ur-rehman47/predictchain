@extends('admin.layout')
@section('title', 'Shift reports — PredictChain Admin')
@section('content')
<div class="mb-5">
    <h1 class="font-display text-4xl uppercase leading-none">Shift reports</h1>
    <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">Expected cash vs counted cash, per shift. A difference is a conversation, not an accusation — check voids and paid-outs first.</p>
</div>
<section class="card-hard overflow-x-auto p-0" aria-label="Shifts table">
    <table class="w-full min-w-[640px] text-left text-sm">
        <thead>
            <tr class="border-b-[3px] border-predictchain-charcoal bg-predictchain-mustard">
                <th class="px-3 py-2">Shift</th>
                <th class="px-3 py-2">Branch</th>
                <th class="px-3 py-2">Opened</th>
                <th class="px-3 py-2">Closed</th>
                <th class="px-3 py-2 text-right">Expected cash</th>
                <th class="px-3 py-2 text-right">Counted</th>
                <th class="px-3 py-2 text-right">Difference</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($shifts as $shift)
                <tr class="border-b border-predictchain-charcoal/10">
                    <td class="px-3 py-2 font-bold"><a href="{{ route('admin.reports.shift', $shift) }}" class="underline underline-offset-2">{{ $shift->user?->name ?? '—' }}</a></td>
                    <td class="px-3 py-2">{{ $shift->branch?->name }}</td>
                    <td class="px-3 py-2">{{ $shift->opened_at->format('j M Y, H:i') }}</td>
                    <td class="px-3 py-2">{{ $shift->closed_at?->format('j M Y, H:i') ?? 'Still open' }}</td>
                    <td class="px-3 py-2 text-right">{{ $shift->expected_cash_minor !== null ? money($shift->expected_cash_minor) : '—' }}</td>
                    <td class="px-3 py-2 text-right">{{ $shift->counted_cash_minor !== null ? money($shift->counted_cash_minor) : '—' }}</td>
                    <td class="px-3 py-2 text-right font-bold {{ ($shift->cash_difference_minor ?? 0) !== 0 ? 'text-predictchain-red' : '' }}">{{ $shift->cash_difference_minor !== null ? money($shift->cash_difference_minor) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-3 py-8 text-center font-semibold">No shifts recorded yet.</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="px-3 py-3">{{ $shifts->links() }}</div>
</section>
@endsection
