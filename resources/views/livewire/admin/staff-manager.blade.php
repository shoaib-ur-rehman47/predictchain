<div>
    <div class="mb-5">
        <h1 class="font-display text-4xl uppercase leading-none">Staff</h1>
        <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">Create and disable users, assign roles and branches, reset POS PINs. PINs are hashed — never shown or logged.</p>
    </div>

    @if ($notice)<p class="mb-4 border-[3px] border-predictchain-charcoal bg-predictchain-leaf/15 px-4 py-3 text-sm font-bold" role="status">{{ $notice }}</p>@endif
    @if ($error)<p class="mb-4 border-[3px] border-predictchain-charcoal bg-predictchain-red/15 px-4 py-3 text-sm font-bold" role="alert">{{ $error }}</p>@endif

    <div class="mb-4 flex flex-wrap gap-3">
        <input wire:model.live.debounce.300ms="search" type="search" placeholder="Name or email…" aria-label="Search staff" class="input-hard !w-64">
        <select wire:model.live="roleFilter" class="input-hard !w-auto" aria-label="Filter by role">
            <option value="">All roles</option>
            @foreach (['admin','sales','kitchen','rider'] as $role)<option value="{{ $role }}">{{ $role }}</option>@endforeach
        </select>
        <button wire:click="newStaff" class="btn btn-primary">+ New staff member</button>
    </div>

    <div class="grid gap-4 lg:grid-cols-5">
        <section class="card-hard overflow-x-auto p-0 lg:col-span-3" aria-label="Staff table">
            <table class="w-full min-w-[520px] text-left text-sm">
                <thead>
                    <tr class="border-b-[3px] border-predictchain-charcoal bg-predictchain-mustard">
                        <th class="px-3 py-2">Person</th>
                        <th class="px-3 py-2">Role / Branch</th>
                        <th class="px-3 py-2">Sales orders</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($staff as $person)
                        <tr class="border-b border-predictchain-charcoal/10">
                            <td class="px-3 py-2 font-bold">{{ $person->name }}<span class="block text-xs font-medium text-predictchain-charcoal/60">{{ $person->email }} · {{ $person->phone }}</span></td>
                            <td class="px-3 py-2"><span class="chip">{{ $person->role }}</span><span class="block text-xs text-predictchain-charcoal/60">{{ $person->branch?->name ?? 'All branches' }} · {{ $person->commission_rate }}% commission</span></td>
                            <td class="px-3 py-2">{{ $person->sales_orders_count }}</td>
                            <td class="px-3 py-2">@if ($person->is_active)<span class="chip is-active">Active</span>@else<span class="chip !border-predictchain-red !text-predictchain-red">Disabled</span>@endif</td>
                            <td class="px-3 py-2 text-right">
                                <button wire:click="editUser({{ $person->id }})" class="chip">Edit</button>
                                <button wire:click="showActivity({{ $person->id }})" class="chip">Activity</button>
                                <button wire:click="toggleActive({{ $person->id }})" wire:confirm="Change active status for {{ $person->name }}?" class="chip">{{ $person->is_active ? 'Disable' : 'Enable' }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-8 text-center font-semibold">No staff match.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="px-3 py-3">{{ $staff->links() }}</div>
        </section>

        <div class="space-y-4 lg:col-span-2">
            <section id="staff-edit-form" wire:key="staff-form-{{ $editingUserId ?? 'new' }}" class="card-hard scroll-mt-24 p-4" aria-label="Staff form">
                <h2 class="font-display text-xl uppercase">{{ $editingUserId ? 'Edit staff' : 'New staff member' }}</h2>
                <form wire:submit="saveUser" class="mt-3 space-y-3">
                    <div><label class="label-hard" for="staff-name">Name</label><input id="staff-name" wire:model="form.name" class="input-hard" required></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="label-hard" for="staff-email">Email</label><input id="staff-email" wire:model="form.email" type="email" class="input-hard" required></div>
                        <div><label class="label-hard" for="staff-phone">Phone</label><input id="staff-phone" wire:model="form.phone" class="input-hard"></div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="label-hard" for="staff-role">Role</label>
                            <select id="staff-role" wire:model="form.role" class="input-hard">
                                @foreach (['admin','sales','kitchen','rider'] as $role)<option value="{{ $role }}">{{ $role }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="label-hard" for="staff-branch">Branch</label>
                            <select id="staff-branch" wire:model="form.branch_id" class="input-hard">
                                <option value="">All branches</option>
                                @foreach ($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="label-hard" for="staff-password">Password {{ $editingUserId ? '(blank = keep)' : '' }}</label><input id="staff-password" wire:model="form.password" type="password" autocomplete="new-password" class="input-hard" @if(!$editingUserId) required @endif></div>
                        <div><label class="label-hard" for="staff-pin">POS PIN (4 digits, blank = keep)</label><input id="staff-pin" wire:model="form.pin" inputmode="numeric" maxlength="4" class="input-hard"></div>
                    </div>
                    <div>
                        <label class="label-hard" for="staff-commission">Commission rate %</label>
                        <input id="staff-commission" wire:model="form.commission_rate" type="number" step="0.01" min="0" max="50" class="input-hard">
                    </div>
                    <label class="flex items-center gap-2 text-sm font-bold"><input type="checkbox" wire:model="form.is_active" class="h-5 w-5 accent-[#e08a2e]"> Account active</label>
                    <div class="flex gap-2">
                        <button type="submit" class="btn btn-primary">Save staff</button>
                        <button type="button" wire:click="resetForm" class="btn btn-ghost">Clear</button>
                    </div>
                </form>
            </section>

            <section class="card-hard p-4" aria-label="Reset PIN">
                <h2 class="font-display text-xl uppercase">Reset a POS PIN</h2>
                <p class="text-sm font-semibold text-predictchain-charcoal/70">Pick a staff member in the table, then set a new 4-digit PIN here. Tell them in person.</p>
                <form wire:submit="resetPin({{ $editingUserId ?? 0 }})" class="mt-3 flex gap-2">
                    <input wire:model="newPin" inputmode="numeric" maxlength="4" placeholder="New PIN" class="input-hard !w-32" aria-label="New 4-digit PIN" required>
                    <button type="submit" class="btn btn-mustard" @if(!$editingUserId) disabled @endif>Reset PIN</button>
                </form>
                @if (!$editingUserId)<p class="mt-2 text-xs font-semibold">Select a staff member first (Edit).</p>@endif
            </section>

            @if ($activityUser)
                <section id="staff-activity" wire:key="staff-activity-{{ $activityUser->id }}" class="card-hard scroll-mt-24 p-4" aria-label="Activity log">
                    <h2 class="font-display text-xl uppercase">Activity — {{ $activityUser->name }}</h2>
                    @forelse ($activity as $entry)
                        <p class="border-b border-predictchain-charcoal/10 py-1.5 text-sm">
                            <span class="font-bold">{{ $entry->action }}</span>
                            <span class="block text-xs text-predictchain-charcoal/60">{{ $entry->created_at->format('j M Y, H:i') }} · {{ $entry->description ?? '—' }}</span>
                        </p>
                    @empty
                        <p class="py-2 text-sm font-semibold">No activity recorded for this user yet.</p>
                    @endforelse
                </section>
            @endif
        </div>
    </div>
</div>
