<div>
    <div class="mb-5">
        <h1 class="font-display text-4xl uppercase leading-none">Site content</h1>
        <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">Home banners, editable pages, and SEO fields — no code changes needed. Opening hours themselves are edited in Branches.</p>
    </div>

    @if ($notice)<p class="mb-4 border-[3px] border-predictchain-charcoal bg-predictchain-leaf/15 px-4 py-3 text-sm font-bold" role="status">{{ $notice }}</p>@endif

    <div class="grid gap-4 lg:grid-cols-5">
        <section class="card-hard overflow-x-auto p-0 lg:col-span-3" aria-label="Content list">
            <table class="w-full min-w-[480px] text-left text-sm">
                <thead>
                    <tr class="border-b-[3px] border-predictchain-charcoal bg-predictchain-mustard">
                        <th class="px-3 py-2">Key</th>
                        <th class="px-3 py-2">Type</th>
                        <th class="px-3 py-2">Title</th>
                        <th class="px-3 py-2">Live window</th>
                        <th class="px-3 py-2 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($contents as $content)
                        <tr class="border-b border-predictchain-charcoal/10">
                            <td class="px-3 py-2 font-bold">{{ $content->key }}</td>
                            <td class="px-3 py-2"><span class="chip">{{ $content->type }}</span></td>
                            <td class="px-3 py-2">{{ $content->title ?? '—' }}</td>
                            <td class="px-3 py-2 text-xs font-semibold">{{ $content->starts_at?->format('j M') ?? '—' }} → {{ $content->ends_at?->format('j M Y') ?? '—' }} @if($content->is_active)<span class="chip is-active !min-h-7 !py-0">Active</span>@endif</td>
                            <td class="px-3 py-2 text-right">
                                <button wire:click="editContent({{ $content->id }})" class="chip">Edit</button>
                                <button wire:click="deleteContent({{ $content->id }})" wire:confirm="Delete {{ $content->key }}?" class="chip !border-predictchain-red !text-predictchain-red">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-8 text-center font-semibold">No content yet. Add the home hero banner first.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-4">
                <h2 class="font-display text-xl uppercase">Opening hours on the site</h2>
                <p class="text-sm font-semibold text-predictchain-charcoal/70">This is what customers see — edit the hours themselves in Branches.</p>
                @foreach ($branches as $branch)
                    <p class="mt-2 border-b border-predictchain-charcoal/10 py-1 text-sm">
                        <span class="font-bold">{{ $branch->name }}</span>
                        @if ($branch->isOpenNow())<span class="chip is-active !min-h-7 !py-0">Open now</span>@else<span class="chip !min-h-7 !py-0">Closed now</span>@endif
                        <span class="block text-xs text-predictchain-charcoal/60">
                            @foreach ($branch->openingHours->sortBy('day_of_week') as $h)
                                {{ ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'][$h->day_of_week] }} {{ $h->is_closed ? 'closed' : substr($h->opens_at, 0, 5).'–'.substr($h->closes_at, 0, 5) }}{{ !$loop->last ? ' · ' : '' }}
                            @endforeach
                        </span>
                    </p>
                @endforeach
            </div>
        </section>

        <section class="card-hard p-4 lg:col-span-2" aria-label="Content form">
            <h2 class="font-display text-xl uppercase">{{ $editingId ? 'Edit content' : 'New content' }}</h2>
            <form wire:submit="save" class="mt-3 space-y-3">
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label-hard" for="content-key">Key</label><input id="content-key" wire:model="form.key" class="input-hard" placeholder="home-hero" required @if($editingId) disabled @endif></div>
                    <div>
                        <label class="label-hard" for="content-type">Type</label>
                        <select id="content-type" wire:model="form.type" class="input-hard">
                            <option value="banner">Banner</option>
                            <option value="page">Page</option>
                            <option value="seo">SEO</option>
                        </select>
                    </div>
                </div>
                <div><label class="label-hard" for="content-title">Title</label><input id="content-title" wire:model="form.title" class="input-hard"></div>
                <div><label class="label-hard" for="content-body">Body</label><textarea id="content-body" wire:model="form.body" rows="5" class="input-hard"></textarea></div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label-hard" for="content-image">Image URL</label><input id="content-image" wire:model="form.image_url" type="url" class="input-hard"></div>
                    <div><label class="label-hard" for="content-link">Link URL</label><input id="content-link" wire:model="form.link_url" class="input-hard"></div>
                </div>
                <div><label class="label-hard" for="content-meta-title">Meta title (SEO)</label><input id="content-meta-title" wire:model="form.meta_title" class="input-hard"></div>
                <div><label class="label-hard" for="content-meta-desc">Meta description (SEO)</label><textarea id="content-meta-desc" wire:model="form.meta_description" rows="2" class="input-hard"></textarea></div>
                <div class="grid grid-cols-3 gap-3">
                    <div><label class="label-hard" for="content-sort">Sort order</label><input id="content-sort" wire:model="form.sort_order" type="number" min="0" class="input-hard"></div>
                    <div><label class="label-hard" for="content-start">Starts</label><input id="content-start" wire:model="form.starts_at" type="datetime-local" class="input-hard"></div>
                    <div><label class="label-hard" for="content-end">Ends</label><input id="content-end" wire:model="form.ends_at" type="datetime-local" class="input-hard"></div>
                </div>
                <label class="flex items-center gap-2 text-sm font-bold"><input type="checkbox" wire:model="form.is_active" class="h-5 w-5 accent-[#e08a2e]"> Active</label>
                <div class="flex gap-2">
                    <button type="submit" class="btn btn-primary">Save content</button>
                    <button type="button" wire:click="resetForm" class="btn btn-ghost">Clear</button>
                </div>
            </form>
        </section>
    </div>
</div>
