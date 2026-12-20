<div>
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-4xl uppercase leading-none">Image Studio</h1>
            <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">One photo shoot for the whole menu. Nothing goes live until you approve it — and you confirm it matches the real recipe.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="chip">{{ $missingImagesCount }} items still need an approved image</span>
            <button wire:click="estimateBulk" class="btn btn-ghost !min-h-10">Estimate bulk cost</button>
        </div>
    </div>

    @if ($notice)<p class="mb-4 border-[3px] border-predictchain-charcoal bg-predictchain-leaf/15 px-4 py-3 text-sm font-bold" role="status">{{ $notice }}</p>@endif
    @if ($error)<p class="mb-4 border-[3px] border-predictchain-charcoal bg-predictchain-red/15 px-4 py-3 text-sm font-bold" role="alert">{{ $error }}</p>@endif

    @if ($bulkEstimateMinor !== null)
        <div class="card-hard mb-4 flex flex-wrap items-center gap-3 bg-predictchain-mustard p-4">
            <p class="text-sm font-bold">Bulk run: {{ $bulkItemCount }} items × 4 variants = {{ money($bulkEstimateMinor) }} estimated ({{ config('image-generation.driver', 'fake') }} driver). Images arrive as pending — approval is still manual, one by one.</p>
            <button wire:click="startBulkGenerate" class="btn btn-primary !min-h-10">Queue bulk generation</button>
            <button wire:click="$set('bulkEstimateMinor', null)" class="btn btn-ghost !min-h-10">Cancel</button>
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-5">
        <section class="card-hard p-4 lg:col-span-2" aria-label="Prompt builder">
            <h2 class="font-display text-xl uppercase">Prompt builder</h2>
            <div class="mt-3 space-y-3">
                <div>
                    <label class="label-hard" for="studio-item">Dish</label>
                    <select id="studio-item" wire:model.live="selectedItemId" wire:change="selectItem($event.target.value)" class="input-hard">
                        @foreach ($items as $it)<option value="{{ $it->id }}">{{ $it->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="label-hard" for="studio-ingredients">Key ingredients</label>
                    <input id="studio-ingredients" wire:model.live="keyIngredients" class="input-hard" placeholder="smashed beef patty, cheddar, pickles, house sauce">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label-hard" for="studio-presentation">Plate / packaging</label>
                        <select id="studio-presentation" wire:model.live="presentation" class="input-hard">
                            @foreach ($presentations as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label-hard" for="studio-angle">Camera angle</label>
                        <select id="studio-angle" wire:model.live="cameraAngle" class="input-hard">
                            @foreach ($cameraAngles as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label-hard" for="studio-lighting">Lighting</label>
                        <select id="studio-lighting" wire:model.live="lighting" class="input-hard">
                            @foreach ($lightings as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label-hard" for="studio-background">Background</label>
                        <select id="studio-background" wire:model.live="background" class="input-hard">
                            @foreach ($backgrounds as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label-hard" for="studio-seed">Seed</label><input id="studio-seed" wire:model.live="seed" type="number" class="input-hard"></div>
                    <div>
                        <label class="label-hard" for="studio-frame">Rotate-view frame (0–7)</label>
                        <input id="studio-frame" wire:model="angle" type="number" min="0" max="7" class="input-hard">
                    </div>
                </div>

                <div class="border-[3px] border-predictchain-charcoal bg-predictchain-cream p-3">
                    <p class="label-hard">Final prompt — live preview</p>
                    <p class="text-sm">{{ $promptPreview }}</p>
                    <p class="mt-2 text-xs font-semibold text-predictchain-charcoal/60">Negative: {{ $negativePrompt }}</p>
                    <p class="mt-1 text-xs font-semibold text-predictchain-charcoal/60">Style lock: {{ $styleLock }}</p>
                </div>

                <button wire:click="generate" wire:loading.attr="disabled" class="btn btn-primary w-full">
                    <span wire:loading.remove>Generate 4 variants</span>
                    <span wire:loading>Generating — this takes a while…</span>
                </button>
                <div wire:loading class="grid grid-cols-2 gap-2" aria-hidden="true">
                    @for ($i = 0; $i < 4; $i++)<div class="skeleton aspect-square"></div>@endfor
                </div>
            </div>
        </section>

        <section class="lg:col-span-3" aria-label="Variants and history">
            <div class="card-hard p-4">
                <h2 class="font-display text-xl uppercase">Awaiting approval</h2>
                @if ($item && $approved->isNotEmpty())
                    <p class="mt-1 text-sm font-semibold">Live now:
                        @foreach ($approved as $img)
                            <span class="chip is-active !min-h-7 !py-0">Frame {{ $img->angle }} · {{ $img->provider }}</span>
                        @endforeach
                        <button wire:click="revert" class="chip">Revert to previous</button>
                    </p>
                @endif

                @if ($pending->isEmpty())
                    <p class="py-6 text-center font-semibold">No pending variants for {{ $item?->name }}. Generate a set on the left.</p>
                @else
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        @foreach ($pending as $variant)
                            <article class="border-[3px] border-predictchain-charcoal bg-predictchain-paper">
                                @if ($variant->getFirstMedia('image'))
                                    <img src="{{ $variant->getFirstMedia('image')->getUrl() }}" alt="Generated variant for {{ $item?->name }}" class="aspect-square w-full object-cover" loading="lazy">
                                @else
                                    <div class="skeleton flex aspect-square items-center justify-center text-sm font-bold">Image processing…</div>
                                @endif
                                <div class="p-3">
                                    <p class="text-xs font-semibold text-predictchain-charcoal/60">{{ $variant->provider }} · {{ $variant->model }} · seed {{ $variant->seed }} · {{ money((int) $variant->cost_minor) }}</p>
                                    <p class="mt-1 text-xs">{{ Str::limit($variant->prompt, 140) }}</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <button wire:click="compare({{ $variant->id }})" class="chip">Compare</button>
                                        <button wire:click="approve({{ $variant->id }})" class="chip is-active">Approve</button>
                                        <button wire:click="reject({{ $variant->id }})" class="chip !border-predictchain-red !text-predictchain-red">Reject</button>
                                    </div>
                                    <div class="mt-2 flex gap-2">
                                        <input wire:model="refineInstruction" placeholder="Refine: make the cheese meltier…" class="input-hard !min-h-10 flex-1" aria-label="Refinement instruction">
                                        <button wire:click="refine({{ $variant->id }})" class="btn btn-mustard !min-h-10 !px-3 text-xs">Refine</button>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                    <label class="mt-3 flex items-start gap-2 text-sm font-bold">
                        <input type="checkbox" wire:model="ingredientConfirmed" class="mt-0.5 h-5 w-5 accent-[#e08a2e]">
                        I confirm the approved image matches the actual recipe — portion, toppings, and presentation are what the customer gets.
                    </label>
                @endif
            </div>

            @if ($comparing && $approved->isNotEmpty())
                <div class="card-hard mt-4 p-4">
                    <h2 class="font-display text-xl uppercase">Side by side — new vs live</h2>
                    <div class="mt-3 grid grid-cols-2 gap-3">
                        <figure>
                            @if ($comparing->getFirstMedia('image'))<img src="{{ $comparing->getFirstMedia('image')->getUrl() }}" alt="New variant" class="aspect-square w-full object-cover">@endif
                            <figcaption class="mt-1 text-xs font-bold uppercase">New variant · {{ $comparing->provider }}</figcaption>
                        </figure>
                        <figure>
                            @if ($approved->first()->getFirstMedia('image'))<img src="{{ $approved->first()->getFirstMedia('image')->getUrl() }}" alt="Current live image" class="aspect-square w-full object-cover">@endif
                            <figcaption class="mt-1 text-xs font-bold uppercase">Live now</figcaption>
                        </figure>
                    </div>
                </div>
            @endif

            <div class="card-hard mt-4 p-4">
                <h2 class="font-display text-xl uppercase">Prompt & seed history</h2>
                @forelse ($history as $entry)
                    <p class="border-b border-predictchain-charcoal/10 py-2 text-sm">
                        <span class="font-bold">{{ $entry->status }} · {{ $entry->provider }} · seed {{ $entry->seed }}</span>
                        <span class="block text-xs text-predictchain-charcoal/60">{{ $entry->created_at->format('j M Y, H:i') }} · by {{ $entry->creator?->name ?? 'system' }} · {{ money((int) $entry->cost_minor) }}</span>
                        <span class="block text-xs">{{ Str::limit($entry->prompt, 180) }}</span>
                    </p>
                @empty
                    <p class="py-2 text-sm font-semibold">No generations yet for this item.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
