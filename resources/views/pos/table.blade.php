@extends('layouts.guest')

@section('title', config('predictchain.name').' — Table '.$table->number)
@section('description', 'Order from table '.$table->number.' at '.$table->branch->name.'. No account needed — pay at the counter.')

@section('content')
<div class="mx-auto max-w-3xl">
    <div class="card-hard p-6 text-center">
        <p class="sticker">Table {{ $table->number }}</p>
        <h1 class="mt-4 font-display text-4xl uppercase">Order from your table</h1>
        <p class="mt-2 text-sm text-predictchain-charcoal/80">
            {{ $table->branch->name }} · Pick your food, send the order, and pay at the counter.
            No account needed.
        </p>
    </div>

    <div class="mt-6">
        @livewire('pos.table-order', ['table' => $table])
    </div>
</div>
@endsection
