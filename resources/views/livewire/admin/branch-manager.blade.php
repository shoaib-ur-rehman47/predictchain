<div x-data x-on:scroll-to-edit-form.window="document.getElementById($event.detail.id)?.scrollIntoView({ behavior: 'smooth', block: 'start' }); document.getElementById($event.detail.focus)?.focus({ preventScroll: true })">
    <div class="mb-5">
        <h1 class="font-display text-4xl uppercase leading-none">Branches & delivery zones</h1>
        <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">Hours, holidays, delivery radius or polygon, fees, minimum order.</p>
    </div>

    @if ($notice)<p class="mb-4 border-[3px] border-predictchain-charcoal bg-predictchain-leaf/15 px-4 py-3 text-sm font-bold" role="status">{{ $notice }}</p>@endif
    @if ($error)<p class="mb-4 border-[3px] border-predictchain-charcoal bg-predictchain-red/15 px-4 py-3 text-sm font-bold" role="alert">{{ $error }}</p>@endif

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach ($branches as $b)
            <button wire:click="selectBranch({{ $b->id }}, true)" class="chip {{ $branchId === $b->id ? 'is-active' : '' }}" aria-pressed="{{ $branchId === $b->id ? 'true' : 'false' }}">
                {{ $b->name }} @if(!$b->is_active)· closed @endif
            </button>
        @endforeach
    </div>

    @if ($branch)
        <div class="grid gap-4 lg:grid-cols-2">
            <section id="branch-edit-form" class="card-hard scroll-mt-24 p-4" aria-label="Branch details">
                <h2 class="font-display text-xl uppercase">{{ $branch->name }}</h2>
                <p class="text-sm font-semibold text-predictchain-charcoal/70">
                    @if ($branch->isOpenNow())<span class="chip is-active">Open now</span>@else<span class="chip !border-predictchain-red !text-predictchain-red">Closed now</span>@endif
                    {{ $branch->city }} · {{ $branch->phone }}
                </p>
                <form wire:submit="saveBranch" class="mt-3 space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="label-hard" for="br-name">Name</label><input id="br-name" wire:model="branchForm.name" class="input-hard" required></div>
                        <div><label class="label-hard" for="br-phone">Phone</label><input id="br-phone" wire:model="branchForm.phone" class="input-hard"></div>
                    </div>
                    <div><label class="label-hard" for="br-address">Address</label><input id="br-address" wire:model="branchForm.address" class="input-hard"></div>
                    <div class="grid grid-cols-3 gap-3">
                        <div><label class="label-hard" for="br-city">City</label><input id="br-city" wire:model="branchForm.city" class="input-hard" required></div>
                        <div><label class="label-hard" for="br-lat">Latitude</label><input id="br-lat" wire:model="branchForm.latitude" type="number" step="0.0000001" class="input-hard"></div>
                        <div><label class="label-hard" for="br-lng">Longitude</label><input id="br-lng" wire:model="branchForm.longitude" type="number" step="0.0000001" class="input-hard"></div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="label-hard" for="br-tax">Tax %</label><input id="br-tax" wire:model="branchForm.tax_percent" type="number" min="0" max="100" class="input-hard"></div>
                        <div><label class="label-hard" for="br-charge">Service charge %</label><input id="br-charge" wire:model="branchForm.service_charge_percent" type="number" min="0" max="100" class="input-hard"></div>
                    </div>
                    <div class="flex flex-wrap gap-4 text-sm font-bold">
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="branchForm.is_active" class="h-5 w-5 accent-[#e08a2e]"> Active</label>
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="branchForm.accepts_delivery" class="h-5 w-5 accent-[#e08a2e]"> Delivery</label>
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="branchForm.accepts_pickup" class="h-5 w-5 accent-[#e08a2e]"> Pickup</label>
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="branchForm.accepts_dine_in" class="h-5 w-5 accent-[#e08a2e]"> Dine-in</label>
                    </div>
                    <button type="submit" class="btn btn-primary">Save branch</button>
                </form>

                <h3 class="label-hard mt-6">Opening hours</h3>
                <form wire:submit="saveHours" class="space-y-2">
                    @foreach ($days as $day => $label)
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            <span class="w-24 font-bold">{{ $label }}</span>
                            <input wire:model="hours.{{ $day }}.opens_at" type="time" class="input-hard !w-28 !min-h-10" aria-label="{{ $label }} opens at">
                            <span>–</span>
                            <input wire:model="hours.{{ $day }}.closes_at" type="time" class="input-hard !w-28 !min-h-10" aria-label="{{ $label }} closes at">
                            <label class="flex items-center gap-1 font-bold"><input type="checkbox" wire:model="hours.{{ $day }}.is_closed" class="h-5 w-5 accent-[#e08a2e]"> Closed</label>
                        </div>
                    @endforeach
                    <button type="submit" class="btn btn-mustard !min-h-10">Save hours</button>
                </form>
            </section>

            <div class="space-y-4">
                <section class="card-hard p-4" aria-label="Delivery zones">
                    <h2 class="font-display text-xl uppercase">Delivery zones</h2>
                    @forelse ($branch->deliveryZones as $zone)
                        <div class="flex items-center justify-between border-b border-predictchain-charcoal/10 py-2 text-sm">
                            <span class="font-bold">{{ $zone->name }}
                                <span class="block text-xs font-medium text-predictchain-charcoal/60">
                                    @if ($zone->polygon) Polygon ({{ count($zone->polygon) }} points) @else Radius {{ $zone->radius_km }} km @endif
                                    · Fee {{ money($zone->fee_minor) }} · Min {{ money($zone->minimum_order_minor) }}
                                </span>
                            </span>
                            <span class="flex gap-2">
                                <button wire:click="editZone({{ $zone->id }})" class="chip">Edit</button>
                                <button wire:click="deleteZone({{ $zone->id }})" wire:confirm="Delete this zone?" class="chip !border-predictchain-red !text-predictchain-red">Delete</button>
                            </span>
                        </div>
                    @empty
                        <p class="py-2 text-sm font-semibold">No zones yet — deliveries cannot be validated without one.</p>
                    @endforelse

                    <form wire:submit="saveZone" class="mt-4 space-y-3">
                        <h3 class="label-hard">{{ $editingZoneId ? 'Edit zone' : 'New zone' }}</h3>
                        <div><label class="label-hard" for="zone-name">Zone name</label><input id="zone-name" wire:model="zoneForm.name" class="input-hard" placeholder="e.g. Gulshan core" required></div>
                        <div class="grid grid-cols-3 gap-3">
                            <div><label class="label-hard" for="zone-radius">Radius (km)</label><input id="zone-radius" wire:model="zoneForm.radius_km" type="number" min="1" max="100" class="input-hard"></div>
                            <div><label class="label-hard" for="zone-fee">Fee (Rs)</label><input id="zone-fee" wire:model="zoneForm.fee" type="number" step="0.01" min="0" class="input-hard" required></div>
                            <div><label class="label-hard" for="zone-min">Min order (Rs)</label><input id="zone-min" wire:model="zoneForm.minimum_order" type="number" step="0.01" min="0" class="input-hard" required></div>
                        </div>
                        <div>
                            <label class="label-hard" for="zone-polygon">Polygon JSON (optional — overrides radius)</label>
                            <textarea id="zone-polygon" wire:model="zoneForm.polygon" rows="2" class="input-hard" placeholder='[[24.86,67.01],[24.90,67.05],[24.84,67.08]]'></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary !min-h-10">Save zone</button>
                    </form>
                </section>

                <section class="card-hard p-4" aria-label="Holidays">
                    <h2 class="font-display text-xl uppercase">Holidays</h2>
                    @forelse ($branch->holidays as $holiday)
                        <p class="flex items-center justify-between border-b border-predictchain-charcoal/10 py-1.5 text-sm">
                            <span class="font-bold">{{ $holiday->date->format('j M Y') }} <span class="font-medium text-predictchain-charcoal/60">{{ $holiday->reason }}</span></span>
                            <button wire:click="deleteHoliday({{ $holiday->id }})" class="chip">Remove</button>
                        </p>
                    @empty
                        <p class="py-2 text-sm font-semibold">No holidays set.</p>
                    @endforelse
                    <form wire:submit="addHoliday" class="mt-3 flex flex-wrap gap-2">
                        <input wire:model="holidayForm.date" type="date" class="input-hard !w-auto" aria-label="Holiday date" required>
                        <input wire:model="holidayForm.reason" placeholder="Reason, e.g. Eid day 1" class="input-hard !w-52" aria-label="Holiday reason">
                        <button type="submit" class="btn btn-mustard !min-h-10">Add holiday</button>
                    </form>
                </section>
            </div>
        </div>
    @else
        <p class="card-hard p-6 font-semibold">No branches yet. Create the first one from the seeder, then manage it here.</p>
    @endif
</div>
