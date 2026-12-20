<div>
    <div class="mb-5">
        <h1 class="font-display text-4xl uppercase leading-none">Settings</h1>
        <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">Branding, currency, notifications, printers, language. Secrets are stored encrypted and never shown again — leave a secret blank to keep the saved value.</p>
    </div>

    @if ($notice)<p class="mb-4 border-[3px] border-predictchain-charcoal bg-predictchain-leaf/15 px-4 py-3 text-sm font-bold" role="status">{{ $notice }}</p>@endif

    <form wire:submit="save" class="space-y-4">
        @foreach ($groups as $group => $fields)
            <section class="card-hard p-4" aria-label="{{ ucfirst($group) }} settings">
                <h2 class="font-display text-xl uppercase">{{ $group }}</h2>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    @foreach ($fields as $key => $meta)
                        <div>
                            <label class="label-hard" for="setting-{{ Str::slug($key) }}">{{ $meta['label'] }}</label>
                            @if ($meta['type'] === 'textarea')
                                <textarea id="setting-{{ Str::slug($key) }}" wire:model="form.{{ $key }}" rows="3" class="input-hard"></textarea>
                            @elseif ($meta['type'] === 'secret')
                                <input id="setting-{{ Str::slug($key) }}" wire:model="form.{{ $key }}" type="password" autocomplete="off" class="input-hard" placeholder="{{ ($savedSecrets[$key] ?? false) ? 'Saved — blank keeps it' : 'Not set yet' }}">
                            @elseif ($meta['type'] === 'number')
                                <input id="setting-{{ Str::slug($key) }}" wire:model="form.{{ $key }}" type="number" step="0.01" class="input-hard">
                            @else
                                <input id="setting-{{ Str::slug($key) }}" wire:model="form.{{ $key }}" type="text" class="input-hard">
                            @endif
                            @error('form.'.$key)<p class="text-sm font-bold text-predictchain-red">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
        <button type="submit" class="btn btn-primary">Save all settings</button>
    </form>
</div>
