@extends('layouts.staff')

@section('content')
<div class="flex items-center justify-between">
    <div>
        <h1 class="font-display text-4xl uppercase">Kitchen display</h1>
        <p class="mt-1 text-sm text-predictchain-charcoal/70">Oldest ticket first. Bump a ticket when it moves to the next stage.</p>
    </div>
    <a href="{{ route('pos.index') }}" class="btn btn-ghost">Back to POS</a>
</div>

<div class="mt-6">
    @livewire('kitchen.kitchen-display')
</div>
@endsection
