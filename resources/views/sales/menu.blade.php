@extends('layouts.staff')

@section('content')
<h1 class="font-display text-4xl uppercase">Sales menu</h1>
<p class="mt-1 text-sm text-predictchain-charcoal/70">Selling prices only — cost prices are never shown to sales staff.</p>

@if ($items->isEmpty())
    <x-empty-state title="No items on sale right now">
        The menu is empty for this branch. Ask an admin to check item availability.
    </x-empty-state>
@else
    <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($items->groupBy(fn ($item) => $item->category?->name ?? 'Menu') as $categoryName => $group)
            <div class="sm:col-span-2 lg:col-span-3">
                <h2 class="font-display text-2xl uppercase">{{ $categoryName }}</h2>
            </div>
            @foreach ($group as $item)
                <article class="card-hard p-4">
                    <h3 class="font-display text-xl uppercase">{{ $item->name }}</h3>
                    @if ($item->description)<p class="mt-1 text-sm text-predictchain-charcoal/80">{{ $item->description }}</p>@endif
                    <p class="mt-3"><x-price :amount="$item->base_price_minor" /></p>
                    @if ($item->variants->isNotEmpty())
                        <ul class="mt-2 text-sm">
                            @foreach ($item->variants as $variant)
                                <li class="flex justify-between border-t border-predictchain-charcoal/10 py-1">
                                    <span>{{ $variant->name }}</span>
                                    <x-price :amount="$variant->price_minor" />
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            @endforeach
        @endforeach
    </div>
@endif
@endsection
