<div x-data x-on:scroll-to-edit-form.window="document.getElementById($event.detail.id)?.scrollIntoView({ behavior: 'smooth', block: 'start' }); document.getElementById($event.detail.focus)?.focus({ preventScroll: true })">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-4xl uppercase leading-none">Menu manager</h1>
            <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">Prices, availability, variants, add-ons, combos. Price changes are audit-logged.</p>
        </div>
        <div class="flex gap-2">
            <button wire:click="exportCsv" class="btn btn-ghost">Export CSV</button>
            <label class="btn btn-mustard cursor-pointer">
                Import CSV
                <input type="file" wire:model="importFile" accept=".csv" class="hidden">
            </label>
        </div>
    </div>

    @if ($notice)
        <p class="mb-4 border-[3px] border-predictchain-charcoal bg-predictchain-leaf/15 px-4 py-3 text-sm font-bold" role="status">{{ $notice }}</p>
    @endif
    @if ($importFile)
        <p class="mb-4 flex items-center gap-3 border-[3px] border-predictchain-charcoal bg-predictchain-paper px-4 py-3 text-sm font-bold">
            {{ $importFile->getClientOriginalName() }} ready to import.
            <button wire:click="importCsv" class="btn btn-primary min-h-9! px-3! py-1! text-xs">Import now</button>
        </p>
    @endif

    <div class="mb-4 flex flex-wrap gap-2" role="tablist" aria-label="Menu sections">
        @foreach (['items' => 'Items', 'categories' => 'Categories', 'combos' => 'Combos', 'addons' => 'Add-ons'] as $key => $label)
            <button wire:click="$set('tab', '{{ $key }}')" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                class="chip {{ $tab === $key ? 'is-active' : '' }}">{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab === 'items')
        <div class="mb-4 flex flex-wrap gap-3">
            <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search items…" aria-label="Search items" class="input-hard w-64!">
            <select wire:model.live="categoryFilter" class="input-hard w-auto!" aria-label="Filter by category">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </select>
            <button wire:click="resetItemForm" class="btn btn-primary">+ New item</button>
        </div>

        <div class="grid gap-4 lg:grid-cols-5">
            <section class="card-hard overflow-x-auto p-0 lg:col-span-3" aria-label="Items table">
                <table class="w-full min-w-140 text-left text-sm">
                    <thead>
                        <tr class="border-b-[3px] border-predictchain-charcoal bg-predictchain-mustard">
                            <th class="px-3 py-2"><button wire:click="sort('name')" class="font-extrabold uppercase">Item</button></th>
                            <th class="px-3 py-2">Category</th>
                            <th class="px-3 py-2"><button wire:click="sort('base_price_minor')" class="font-extrabold uppercase">Price</button></th>
                            @if ($canSeeCost)<th class="px-3 py-2">Cost</th>@endif
                            <th class="px-3 py-2">Status</th>
                            <th class="px-3 py-2 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $item)
                            <tr class="border-b border-predictchain-charcoal/10">
                                <td class="px-3 py-2 font-bold">{{ $item->name }}
                                    @if ($item->is_featured)<span class="sticker px-1.5! py-0! text-[10px]!">Featured</span>@endif
                                    @if ($item->is_spicy)<span class="font-extrabold text-predictchain-chilli">SPICY</span>@endif
                                </td>
                                <td class="px-3 py-2">{{ $item->category?->name }}</td>
                                <td class="px-3 py-2 font-display">{{ money($item->base_price_minor) }}</td>
                                @if ($canSeeCost)<td class="px-3 py-2">{{ $item->cost_price_minor !== null ? money($item->cost_price_minor) : '—' }}</td>@endif
                                <td class="px-3 py-2">
                                    <button wire:click="toggleAvailability({{ $item->id }})" class="chip {{ $item->is_available ? 'is-active' : '' }}" aria-pressed="{{ $item->is_available ? 'true' : 'false' }}">
                                        {{ $item->is_available ? 'Available' : 'Off menu' }}
                                    </button>
                                </td>
                                <td class="px-3 py-2 text-right">
                                    <button wire:click="moveItem({{ $item->id }}, -1)" class="chip" aria-label="Move {{ $item->name }} up">↑</button>
                                    <button wire:click="moveItem({{ $item->id }}, 1)" class="chip" aria-label="Move {{ $item->name }} down">↓</button>
                                    <button wire:click="editItem({{ $item->id }})" class="chip">Edit</button>
                                    <button wire:click="deleteItem({{ $item->id }})" wire:confirm="Delete {{ $item->name }}? This soft-deletes it." class="chip border-predictchain-red! text-predictchain-red!">Delete</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-8 text-center font-semibold">No items match. Try a different search, or add the first one.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="px-3 py-3">{{ $items->links() }}</div>
            </section>

            <section id="item-edit-form" class="card-hard scroll-mt-24 p-4 lg:col-span-2" aria-label="Item form">
                <h2 class="font-display text-xl uppercase">{{ $editingItemId ? 'Edit item' : 'New item' }}</h2>
                <form wire:submit="saveItem" class="mt-3 space-y-3">
                    <div>
                        <label class="label-hard" for="item-name">Name</label>
                        <input id="item-name" wire:model="itemForm.name" class="input-hard" required>
                        @error('itemForm.name')<p class="text-sm font-bold text-predictchain-red">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="label-hard" for="item-category">Category</label>
                            <select id="item-category" wire:model="itemForm.category_id" class="input-hard">
                                <option value="">Pick one…</option>
                                @foreach ($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach
                            </select>
                            @error('itemForm.category_id')<p class="text-sm font-bold text-predictchain-red">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="label-hard" for="item-price">Price (Rs)</label>
                            <input id="item-price" wire:model="itemForm.base_price" type="number" step="0.01" min="0" class="input-hard" required>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="label-hard" for="item-cost">Cost price (Rs) — admin only</label>
                            <input id="item-cost" wire:model="itemForm.cost_price" type="number" step="0.01" min="0" class="input-hard">
                        </div>
                        <div>
                            <label class="label-hard" for="item-prep">Prep (minutes)</label>
                            <input id="item-prep" wire:model="itemForm.prep_time_minutes" type="number" min="1" max="180" class="input-hard">
                        </div>
                    </div>
                    <div>
                        <label class="label-hard" for="item-desc">Description</label>
                        <textarea id="item-desc" wire:model="itemForm.description" rows="2" class="input-hard"></textarea>
                    </div>
                    <div>
                        <label class="label-hard" for="item-photo">Product photo</label>
                        @if (! empty($currentPhotoUrl))
                            <img src="{{ $currentPhotoUrl }}" alt="Current product photo" class="mb-2 aspect-square w-28 object-cover">
                        @endif
                        <input id="item-photo" type="file" wire:model="itemPhoto" accept="image/jpeg,image/png,image/webp" class="input-hard">
                        <p class="mt-1 text-xs font-semibold text-predictchain-charcoal/60">JPG, PNG or WebP, up to 5 MB. Square 1200×1200 works best. Uploading replaces the current approved image when you save.</p>
                        <p wire:loading wire:target="itemPhoto" class="text-sm font-bold">Uploading photo…</p>
                        @if ($itemPhoto && method_exists($itemPhoto, 'isPreviewable') && $itemPhoto->isPreviewable())
                            <img src="{{ $itemPhoto->temporaryUrl() }}" alt="New product photo preview" class="mt-2 aspect-square w-28 object-cover">
                        @endif
                        @error('itemPhoto')<p class="text-sm font-bold text-predictchain-red">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label-hard" for="item-allergens">Allergens (comma separated)</label>
                        <input id="item-allergens" wire:model="itemForm.allergens" class="input-hard" placeholder="gluten, dairy, egg">
                    </div>
                    <div class="grid grid-cols-2 gap-2 text-sm font-bold">
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="itemForm.is_available" class="h-5 w-5 accent-[#e08a2e]"> Available</label>
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="itemForm.is_featured" class="h-5 w-5 accent-[#e08a2e]"> Featured</label>
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="itemForm.is_spicy" class="h-5 w-5 accent-[#e08a2e]"> Spicy</label>
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="itemForm.is_vegetarian" class="h-5 w-5 accent-[#e08a2e]"> Vegetarian</label>
                    </div>
                    <fieldset>
                        <legend class="label-hard">Sizes / variants</legend>
                        @foreach ($variantRows as $i => $row)
                            <div class="mb-2 flex gap-2">
                                <input wire:model="variantRows.{{ $i }}.name" placeholder="Regular" class="input-hard" aria-label="Variant name">
                                <input wire:model="variantRows.{{ $i }}.price" type="number" step="0.01" min="0" placeholder="Rs" class="input-hard w-28!" aria-label="Variant price in rupees">
                            </div>
                        @endforeach
                        <button type="button" wire:click="$set('variantRows', [...$variantRows, ['name' => '', 'price' => '']])" class="chip">+ Add variant</button>
                    </fieldset>
                    <fieldset>
                        <legend class="label-hard">Add-on groups</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($addonGroups as $group)
                                <label class="chip" aria-pressed="{{ in_array($group->id, $selectedAddonGroups) ? 'true' : 'false' }}">
                                    <input type="checkbox" wire:model="selectedAddonGroups" value="{{ $group->id }}" class="sr-only"> {{ $group->name }}
                                </label>
                            @endforeach
                        </div>
                        @if ($addonGroups->isEmpty())<p class="text-xs font-semibold text-predictchain-charcoal/60">No add-on groups yet — add them in the database seeder or a later admin screen.</p>@endif
                    </fieldset>
                    <div class="flex gap-2">
                        <button type="submit" class="btn btn-primary">Save item</button>
                        <button type="button" wire:click="resetItemForm" class="btn btn-ghost">Clear</button>
                    </div>
                </form>
            </section>
        </div>
    @endif

    @if ($tab === 'categories')
        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card-hard p-4">
                <h2 class="font-display text-xl uppercase">Categories</h2>
                @forelse ($categories as $category)
                    <div class="flex items-center justify-between border-b border-predictchain-charcoal/10 py-2 text-sm">
                        <span class="font-bold">{{ $category->sort_order }}. {{ $category->name }} <span class="font-medium text-predictchain-charcoal/60">({{ $category->items_count ?? $category->items()->count() }} items)</span></span>
                        <span class="flex gap-2">
                            <button wire:click="editCategory({{ $category->id }})" class="chip">Edit</button>
                            <button wire:click="deleteCategory({{ $category->id }})" wire:confirm="Delete this category?" class="chip border-predictchain-red! text-predictchain-red!">Delete</button>
                        </span>
                    </div>
                @empty
                    <p class="py-3 text-sm font-semibold">No categories yet.</p>
                @endforelse
            </section>
            <section class="card-hard p-4">
                <h2 class="font-display text-xl uppercase">{{ $editingCategoryId ? 'Edit category' : 'New category' }}</h2>
                <form wire:submit="saveCategory" class="mt-3 space-y-3">
                    <div><label class="label-hard" for="cat-name">Name</label><input id="cat-name" wire:model="categoryForm.name" class="input-hard" required></div>
                    <div><label class="label-hard" for="cat-desc">Description</label><textarea id="cat-desc" wire:model="categoryForm.description" rows="2" class="input-hard"></textarea></div>
                    <div><label class="label-hard" for="cat-sort">Sort order</label><input id="cat-sort" wire:model="categoryForm.sort_order" type="number" min="0" class="input-hard"></div>
                    <button type="submit" class="btn btn-primary">Save category</button>
                </form>
            </section>
        </div>
    @endif

    @if ($tab === 'combos')
        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card-hard p-4">
                <h2 class="font-display text-xl uppercase">Combos & deals</h2>
                @forelse ($combos as $combo)
                    <div class="border-b border-predictchain-charcoal/10 py-3">
                        <p class="font-bold">{{ $combo->name }} <span class="price-tag text-sm!">{{ money($combo->price_minor) }}</span></p>
                        <p class="text-sm text-predictchain-charcoal/70">{{ $combo->comboItems->map(fn ($ci) => $ci->quantity.'× '.$ci->item?->name)->join(', ') }}</p>
                        <p class="text-xs font-semibold">{{ $combo->is_available ? 'Available' : 'Off menu' }} @if($combo->starts_at)· {{ $combo->starts_at->format('j M') }} – {{ $combo->ends_at?->format('j M Y') ?? 'open-ended' }}@endif</p>
                    </div>
                @empty
                    <p class="py-3 text-sm font-semibold">No combos yet — build the first family deal below.</p>
                @endforelse
            </section>
            <section class="card-hard p-4">
                <h2 class="font-display text-xl uppercase">New combo</h2>
                <form wire:submit="saveCombo" class="mt-3 space-y-3">
                    <div><label class="label-hard" for="combo-name">Name</label><input id="combo-name" wire:model="comboForm.name" class="input-hard" required></div>
                    <div><label class="label-hard" for="combo-price">Price (Rs)</label><input id="combo-price" wire:model="comboForm.price" type="number" step="0.01" min="0" class="input-hard" required></div>
                    <div><label class="label-hard" for="combo-desc">Description</label><textarea id="combo-desc" wire:model="comboForm.description" rows="2" class="input-hard"></textarea></div>
                    <fieldset>
                        <legend class="label-hard">Items in the combo</legend>
                        @foreach ($comboItems as $i => $row)
                            <div class="mb-2 flex gap-2">
                                <select wire:model="comboItems.{{ $i }}.item_id" class="input-hard" aria-label="Combo item">
                                    <option value="">Pick an item…</option>
                                    @foreach ($allItems as $it)<option value="{{ $it->id }}">{{ $it->name }}</option>@endforeach
                                </select>
                                <input wire:model="comboItems.{{ $i }}.quantity" type="number" min="1" max="10" class="input-hard w-20!" aria-label="Quantity">
                            </div>
                        @endforeach
                        <button type="button" wire:click="$set('comboItems', [...$comboItems, ['item_id' => '', 'quantity' => 1]])" class="chip">+ Add item</button>
                    </fieldset>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="label-hard" for="combo-start">Starts</label><input id="combo-start" wire:model="comboForm.starts_at" type="datetime-local" class="input-hard"></div>
                        <div><label class="label-hard" for="combo-end">Ends</label><input id="combo-end" wire:model="comboForm.ends_at" type="datetime-local" class="input-hard"></div>
                    </div>
                    <button type="submit" class="btn btn-primary">Save combo</button>
                </form>
            </section>
        </div>
    @endif

    @if ($tab === 'addons')
        <section class="card-hard p-4">
            <h2 class="font-display text-xl uppercase">Add-on groups</h2>
            @forelse ($addonGroups as $group)
                <div class="border-b border-predictchain-charcoal/10 py-3">
                    <p class="font-bold">{{ $group->name }} <span class="text-xs font-semibold text-predictchain-charcoal/60">pick {{ $group->min_select }}–{{ $group->max_select }}</span></p>
                    <p class="text-sm">{{ $group->addons->map(fn ($a) => $a->name.' ('.money($a->price_minor).')')->join(', ') ?: 'No add-ons in this group yet.' }}</p>
                </div>
            @empty
                <p class="py-3 text-sm font-semibold">No add-on groups yet. Seed data includes “Extra Toppings” and “Extra Sauces” — run the seeders if this is empty.</p>
            @endforelse
        </section>
    @endif
</div>
