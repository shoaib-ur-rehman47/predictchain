<div>
@if ($open && $item)
    <div class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="customizer-title">
        <button type="button" wire:click="close" class="fixed inset-0 cursor-default bg-ink/70" aria-label="Close customizer"></button>

        <div class="relative mx-auto my-6 w-full max-w-2xl border border-gold/40 bg-surface shadow-2xl">
            <div class="flex items-start justify-between gap-4 border-b border-gold/40 bg-amber px-5 py-4 text-ink">
                <div>
                    <h2 id="customizer-title" class="font-display text-2xl tracking-wide sm:text-3xl">{{ $item->name }}</h2>
                    <p class="text-sm font-bold">{{ $item->category?->name }} · ready in ~{{ $item->prep_time_minutes }} min</p>
                </div>
                <button type="button" wire:click="close" class="btn btn-ghost !min-h-11 !px-3" aria-label="Close customizer">✕</button>
            </div>

            <div class="p-5">
                {{-- Rotate view: drag or tap through the approved angle shots --}}
                @php $frames = $this->frames(); @endphp
                <div class="border border-gold/40" style="background-color: {{ $item->dominant_color ?: '#c9a35c' }}"
                     x-data="{ startX: null }"
                     @pointerdown="startX = $event.clientX"
                     @pointerup="if (startX !== null) { const dx = $event.clientX - startX; if (dx > 30) $wire.prevFrame(); if (dx < -30) $wire.nextFrame(); startX = null; }">
                    <img src="{{ $frames[$frame] ?? $frames[0] }}" alt="{{ $item->name }} — view {{ $frame + 1 }} of {{ count($frames) }}"
                         width="800" height="500" class="aspect-[8/5] w-full object-cover select-none" draggable="false">
                </div>
                @if (count($frames) > 1)
                    <div class="mt-3 flex items-center justify-between gap-3">
                        <button type="button" wire:click="prevFrame" class="btn btn-ghost !min-h-11" aria-label="Previous angle">← Prev</button>
                        <p class="text-xs font-bold tracking-wide uppercase" aria-live="polite">Drag the photo — angle {{ $frame + 1 }} of {{ count($frames) }}</p>
                        <button type="button" wire:click="nextFrame" class="btn btn-ghost !min-h-11" aria-label="Next angle">Next →</button>
                    </div>
                    <div class="mt-3 flex gap-2 overflow-x-auto" role="tablist" aria-label="Photo angles">
                        @foreach ($frames as $i => $url)
                            <button type="button" wire:click="$set('frame', {{ $i }})" role="tab" aria-selected="{{ $frame === $i ? 'true' : 'false' }}"
                                    class="h-16 w-24 shrink-0 overflow-hidden border @if($frame === $i) border-amber @else border-gold/40 @endif" aria-label="View angle {{ $i + 1 }}">
                                <img src="{{ $url }}" alt="" class="h-full w-full object-cover" loading="lazy">
                            </button>
                        @endforeach
                    </div>
                @endif

                @if ($item->description)
                    <p class="mt-4 leading-relaxed">{{ $item->description }}</p>
                @endif

                @if ($item->variants->isNotEmpty())
                    <fieldset class="mt-6">
                        <legend class="label-hard">Size</legend>
                        <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Size">
                            @foreach ($item->variants as $variant)
                                <button type="button" wire:click="$set('variantId', {{ $variant->id }})" role="radio" aria-checked="{{ $variantId === $variant->id ? 'true' : 'false' }}"
                                        class="chip !min-h-11 @if($variantId === $variant->id) is-active @endif">
                                    {{ $variant->name }} — <x-price :amount="$variant->price_minor" />
                                </button>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                @foreach ($item->addonGroups as $group)
                    <fieldset class="mt-6">
                        <legend class="label-hard">{{ $group->name }}
                            <span class="font-bold normal-case">({{ $group->is_required ? 'pick at least '.$group->min_select : 'optional' }}, max {{ $group->max_select }})</span>
                        </legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($group->addons as $addon)
                                <button type="button" wire:click="toggleAddon({{ $group->id }}, {{ $addon->id }})"
                                        aria-pressed="{{ in_array($addon->id, $selectedAddons[$group->id] ?? [], true) ? 'true' : 'false' }}"
                                        class="chip !min-h-11 @if(in_array($addon->id, $selectedAddons[$group->id] ?? [], true)) is-active @endif">
                                    {{ $addon->name }} +<x-price :amount="$addon->price_minor" />
                                </button>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach

                <div class="mt-6">
                    <p class="label-hard" id="remove-label">Take it off</p>
                    <div class="flex flex-wrap gap-2" role="group" aria-labelledby="remove-label">
                        @foreach (\App\Livewire\Public\ItemCustomizer::REMOVABLE_CHIPS as $chip)
                            <button type="button" wire:click="toggleRemoved('{{ $chip }}')" aria-pressed="{{ in_array($chip, $removedChips, true) ? 'true' : 'false' }}"
                                    class="chip @if(in_array($chip, $removedChips, true)) is-active @endif">No {{ $chip }}</button>
                        @endforeach
                    </div>
                    <label class="sr-only" for="removed-text">Other ingredients to remove, separated by commas</label>
                    <input id="removed-text" type="text" wire:model="removedText" placeholder="Anything else to leave out? e.g. olives, mushrooms"
                           class="input-hard mt-2">
                </div>

                <div class="mt-4">
                    <label class="label-hard" for="item-note">Special note for the kitchen</label>
                    <input id="item-note" type="text" wire:model="note" maxlength="200" placeholder="Extra crispy, light on the sauce…" class="input-hard">
                </div>

                <div class="mt-4 flex flex-wrap gap-x-6 gap-y-2 text-sm">
                    @if (($item->nutrition['calories'] ?? null) !== null)
                        <span><strong>{{ $item->nutrition['calories'] }}</strong> kcal</span>
                    @endif
                    @if (($item->nutrition['protein_g'] ?? null) !== null)
                        <span>Protein <strong>{{ $item->nutrition['protein_g'] }}g</strong></span>
                    @endif
                    @if (($item->nutrition['carbs_g'] ?? null) !== null)
                        <span>Carbs <strong>{{ $item->nutrition['carbs_g'] }}g</strong></span>
                    @endif
                    @if (($item->nutrition['fat_g'] ?? null) !== null)
                        <span>Fat <strong>{{ $item->nutrition['fat_g'] }}g</strong></span>
                    @endif
                    @if (! empty($item->allergens))
                        <span>Allergens: <strong>{{ implode(', ', $item->allergens) }}</strong></span>
                    @endif
                </div>

                @if ($error)
                    <p class="mt-4 border border-chilli-bright bg-surface px-3 py-2 text-sm font-bold text-chilli-bright" role="alert">{{ $error }}</p>
                @endif

                <div class="mt-6 flex flex-wrap items-center gap-3 border-t border-gold/40 pt-4">
                    <div class="flex items-center gap-2">
                        <button type="button" wire:click="decrementQty" class="btn btn-ghost !min-h-11 !px-3" aria-label="Decrease quantity">−</button>
                        <span class="min-w-8 text-center text-lg font-extrabold" aria-live="polite">{{ $qty }}</span>
                        <button type="button" wire:click="incrementQty" class="btn btn-ghost !min-h-11 !px-3" aria-label="Increase quantity">+</button>
                    </div>
                    <button type="button" wire:click="addToCart" wire:loading.attr="disabled" class="btn btn-primary flex-1 !min-h-12">
                        Add to cart — <x-price :amount="$this->unitPrice * $qty" />
                    </button>
                </div>
                <p class="mt-2 text-xs text-muted">Price is calculated on our server, not in your browser — what you see is what you pay.</p>
            </div>
        </div>
    </div>
@endif
</div>
