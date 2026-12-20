<div>
    {{-- Sticky category nav + search --}}
    <div class="sticky top-[57px] z-30 border-b border-gold/40 bg-ink py-3 md:top-[65px]">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-2 px-4">
            <label class="sr-only" for="menu-search">Search the menu</label>
            <input id="menu-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Search burgers, broast, fries…"
                   class="input-hard max-w-xs flex-1" autocomplete="off">
            <div class="flex flex-wrap gap-2" role="group" aria-label="Dietary filters">
                @foreach (['all' => 'Everything', 'vegetarian' => 'Veg', 'spicy' => 'Spicy', 'featured' => 'House picks'] as $value => $label)
                    <button type="button" wire:click="$set('filter', '{{ $value }}')" aria-pressed="{{ $filter === $value ? 'true' : 'false' }}"
                            class="chip @if($filter === $value) is-active @endif">{{ $label }}</button>
                @endforeach
            </div>
        </div>
        <nav class="mx-auto mt-3 flex max-w-7xl gap-2 overflow-x-auto px-4 pb-1" aria-label="Categories">
            <button type="button" wire:click="selectCategory('all')" aria-pressed="{{ $category === 'all' ? 'true' : 'false' }}"
                    class="chip shrink-0 @if($category === 'all') is-active @endif">All</button>
            @foreach ($categories as $cat)
                <button type="button" wire:click="selectCategory('{{ $cat->slug }}')" aria-pressed="{{ $category === $cat->slug ? 'true' : 'false' }}"
                        class="chip shrink-0 @if($category === $cat->slug) is-active @endif">
                    {{ $cat->name }} <span class="opacity-60">({{ $cat->items_count }})</span>
                </button>
            @endforeach
        </nav>
    </div>

    <div class="mx-auto max-w-7xl px-4 py-8">
        <div wire:loading.flex class="mb-6 gap-3" aria-hidden="true">
            @for ($i = 0; $i < 4; $i++)
                <div class="skeleton h-64 flex-1"></div>
            @endfor
        </div>

        @if ($items->isEmpty())
            <x-empty-state title="Nothing on the grill matches that" action-label="See the full menu" :action-url="route('menu')">
                <p>Try a different search word, or clear the filters — the zinger is still there, we promise.</p>
            </x-empty-state>
        @else
            <p class="mb-4 text-sm font-bold tracking-wide uppercase" aria-live="polite">
                {{ $items->total() }} {{ \Illuminate\Support\Str::plural('item', $items->total()) }}
                @if ($search !== '') for “{{ $search }}” @endif
            </p>
            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($items as $item)
                    <x-menu-card :item="$item" quick-add />
                @endforeach
            </div>
            <div class="mt-10">{{ $items->links() }}</div>
        @endif
    </div>
</div>
