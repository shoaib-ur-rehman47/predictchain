<div>
    <div class="mb-5">
        <h1 class="font-display text-4xl uppercase leading-none">Promotions</h1>
        <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">Promo codes, scheduled deals, and happy hours. A promotion with no code is an automatic deal — it applies itself inside its window.</p>
    </div>

    @if ($notice)<p class="mb-4 border-[3px] border-predictchain-charcoal bg-predictchain-leaf/15 px-4 py-3 text-sm font-bold" role="status">{{ $notice }}</p>@endif

    <div class="grid gap-4 lg:grid-cols-5">
        <section class="card-hard overflow-x-auto p-0 lg:col-span-3" aria-label="Promotions table">
            <table class="w-full min-w-[520px] text-left text-sm">
                <thead>
                    <tr class="border-b-[3px] border-predictchain-charcoal bg-predictchain-mustard">
                        <th class="px-3 py-2">Code / Deal</th>
                        <th class="px-3 py-2">Offer</th>
                        <th class="px-3 py-2">Window</th>
                        <th class="px-3 py-2">Use</th>
                        <th class="px-3 py-2 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($promotions as $promo)
                        <tr class="border-b border-predictchain-charcoal/10">
                            <td class="px-3 py-2 font-bold">{{ $promo->code ?? '— auto —' }}<span class="block text-xs font-medium text-predictchain-charcoal/60">{{ $promo->name }}</span></td>
                            <td class="px-3 py-2">
                                @if ($promo->type === 'percent'){{ $promo->value_minor }}% off
                                @elseif ($promo->type === 'fixed'){{ money($promo->value_minor) }} off
                                @else Free delivery @endif
                                @if ($promo->max_discount_minor)<span class="block text-xs">max {{ money($promo->max_discount_minor) }}</span>@endif
                                <span class="block text-xs">min {{ money($promo->minimum_order_minor) }}</span>
                            </td>
                            <td class="px-3 py-2 text-xs font-semibold">
                                {{ $promo->starts_at?->format('j M H:i') ?? 'now' }} → {{ $promo->ends_at?->format('j M H:i') ?? 'open' }}
                                <span class="block">@if ($promo->isLive())<span class="chip is-active !min-h-7 !py-0">Live</span>@else<span class="chip !min-h-7 !py-0">Not live</span>@endif</span>
                            </td>
                            <td class="px-3 py-2">{{ $promo->redemptions_count }}{{ $promo->usage_limit ? ' / '.$promo->usage_limit : '' }}</td>
                            <td class="px-3 py-2 text-right">
                                <button wire:click="editPromotion({{ $promo->id }})" class="chip">Edit</button>
                                <button wire:click="toggleActive({{ $promo->id }})" class="chip">{{ $promo->is_active ? 'Pause' : 'Resume' }}</button>
                                <button wire:click="deletePromotion({{ $promo->id }})" wire:confirm="Delete {{ $promo->code ?? $promo->name }}?" class="chip !border-predictchain-red !text-predictchain-red">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-8 text-center font-semibold">No promotions yet. Start with a launch code below.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="px-3 py-3">{{ $promotions->links() }}</div>
        </section>

        <section class="card-hard p-4 lg:col-span-2" aria-label="Promotion form">
            <h2 class="font-display text-xl uppercase">{{ $editingId ? 'Edit promotion' : 'New promotion' }}</h2>
            <form wire:submit="save" class="mt-3 space-y-3">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label-hard" for="promo-code">Code (blank = auto deal)</label>
                        <input id="promo-code" wire:model="form.code" class="input-hard uppercase" placeholder="BURGER10">
                        @error('form.code')<p class="text-sm font-bold text-predictchain-red">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label-hard" for="promo-type">Type</label>
                        <select id="promo-type" wire:model="form.type" class="input-hard">
                            <option value="percent">Percent off</option>
                            <option value="fixed">Fixed amount off</option>
                            <option value="free_delivery">Free delivery</option>
                        </select>
                    </div>
                </div>
                <div><label class="label-hard" for="promo-name">Name</label><input id="promo-name" wire:model="form.name" class="input-hard" placeholder="e.g. Launch week — 10% off" required></div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="label-hard" for="promo-value">@if (($form['type'] ?? 'percent') === 'percent')Percent % @else Amount (Rs) @endif</label>
                        <input id="promo-value" wire:model="form.value" type="number" step="0.01" min="0" class="input-hard">
                    </div>
                    <div><label class="label-hard" for="promo-max">Max discount (Rs)</label><input id="promo-max" wire:model="form.max_discount" type="number" step="0.01" min="0" class="input-hard"></div>
                    <div><label class="label-hard" for="promo-min">Min order (Rs)</label><input id="promo-min" wire:model="form.minimum_order" type="number" step="0.01" min="0" class="input-hard"></div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label-hard" for="promo-limit">Usage limit (total)</label><input id="promo-limit" wire:model="form.usage_limit" type="number" min="1" class="input-hard" placeholder="Unlimited"></div>
                    <div><label class="label-hard" for="promo-per">Per-customer limit</label><input id="promo-per" wire:model="form.per_customer_limit" type="number" min="1" class="input-hard"></div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label-hard" for="promo-start">Starts (happy hour start)</label><input id="promo-start" wire:model="form.starts_at" type="datetime-local" class="input-hard"></div>
                    <div><label class="label-hard" for="promo-end">Ends</label><input id="promo-end" wire:model="form.ends_at" type="datetime-local" class="input-hard"></div>
                </div>
                <p class="text-xs font-semibold text-predictchain-charcoal/60">Happy hour tip: leave the code blank, set type to percent, and set a daily window (e.g. 16:00–18:00). It applies automatically.</p>
                <label class="flex items-center gap-2 text-sm font-bold"><input type="checkbox" wire:model="form.is_active" class="h-5 w-5 accent-[#e08a2e]"> Active</label>
                <div class="flex gap-2">
                    <button type="submit" class="btn btn-primary">Save promotion</button>
                    <button type="button" wire:click="resetForm" class="btn btn-ghost">Clear</button>
                </div>
            </form>
        </section>
    </div>
</div>
