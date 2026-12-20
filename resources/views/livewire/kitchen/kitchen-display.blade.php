<div wire:poll.{{ $pollSeconds }}s id="kitchen-board" data-count="{{ $orders->count() }}" class="space-y-4">
    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filter by station">
        @foreach ($stations as $value => $label)
            <button type="button" class="chip" aria-pressed="{{ $station === $value ? 'true' : 'false' }}" wire:click="$set('station', '{{ $value }}')">{{ $label }}</button>
        @endforeach
        <span class="ml-auto text-sm text-predictchain-charcoal/70">Auto-refreshes every {{ $pollSeconds }}s · late after {{ $lateMinutes }} min</span>
    </div>

    @if ($orders->isEmpty())
        <x-empty-state title="All caught up">
            No tickets waiting. New orders will appear here the moment they are sent to the kitchen.
        </x-empty-state>
    @else
        <div class="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
            @foreach ($orders as $order)
                @php $late = $this->isLate($order); $age = $this->ageMinutes($order); @endphp
                <article class="card-hard p-5 {{ $late ? '!border-predictchain-red !bg-predictchain-red/5' : '' }}" aria-label="Ticket {{ $order->order_number }}">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h2 class="font-display text-2xl uppercase">{{ $order->order_number }}</h2>
                            <p class="text-sm font-bold">
                                @if ($order->table) Table {{ $order->table->number }} ·
                                @endif {{ ucfirst(str_replace('_', ' ', $order->channel->value)) }}
                                @if ($order->token_number) · Token {{ $order->token_number }} @endif
                            </p>
                        </div>
                        <span class="sticker {{ $late ? '!bg-predictchain-red !text-predictchain-cream' : '' }}">{{ $age }} min{{ $late ? ' — LATE' : '' }}</span>
                    </div>
                    <p class="mt-1 text-xs font-bold tracking-wider uppercase">
                        {{ str_replace('_', ' ', $order->status->value) }} · Station: {{ $this->orderStation($order) }}
                    </p>
                    <ul class="mt-3 space-y-2 border-t-[3px] border-predictchain-charcoal pt-3">
                        @foreach ($order->items as $line)
                            <li>
                                <span class="text-lg font-bold">{{ $line->quantity }}x {{ $line->name }}</span>
                                @foreach ($line->addons as $addon)
                                    <span class="block pl-4 text-sm">+ {{ $addon->name }} x{{ $addon->quantity }}</span>
                                @endforeach
                                @if ($line->removed_ingredients)
                                    <span class="block pl-4 text-sm font-bold text-predictchain-red">NO: {{ implode(', ', (array) $line->removed_ingredients) }}</span>
                                @endif
                                @if ($line->special_note)
                                    <span class="block pl-4 text-sm font-bold text-predictchain-red">NOTE: {{ $line->special_note }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($order->special_note)
                        <p class="mt-2 text-sm italic">Order note: {{ $order->special_note }}</p>
                    @endif
                    <button type="button" class="btn btn-primary mt-4 min-h-12 w-full" wire:click="bump({{ $order->id }})" wire:loading.attr="disabled">
                        @if ($order->status->value === 'ready') Serve @else Bump to {{ $order->status->value === 'sent_to_kitchen' ? 'preparing' : 'ready' }} @endif
                    </button>
                </article>
            @endforeach
        </div>
    @endif

    <script>
        // Audible alert for new tickets: compare the board's ticket count
        // after each Livewire morph and beep (WebAudio, no audio file).
        // Sound can be muted from the button below; the board still polls.
        (function () {
            if (window.__predictchainKdsBeep) return;
            window.__predictchainKdsBeep = true;
            let muted = false;
            let lastCount = Number(document.getElementById('kitchen-board')?.dataset.count || 0);
            function beep() {
                if (muted || !window.AudioContext) return;
                const ctx = new AudioContext();
                [0, 0.25].forEach((delay) => {
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.connect(gain); gain.connect(ctx.destination);
                    osc.frequency.value = 880;
                    gain.gain.setValueAtTime(0.15, ctx.currentTime + delay);
                    osc.start(ctx.currentTime + delay);
                    osc.stop(ctx.currentTime + delay + 0.2);
                });
            }
            document.addEventListener('livewire:initialized', () => {
                Livewire.hook('morph.updated', () => {
                    const board = document.getElementById('kitchen-board');
                    if (!board) return;
                    const count = Number(board.dataset.count || 0);
                    if (count > lastCount) beep();
                    lastCount = count;
                });
            });
            document.getElementById('kds-mute')?.addEventListener('click', (e) => {
                muted = !muted;
                e.currentTarget.textContent = muted ? 'Unmute alerts' : 'Mute alerts';
            });
        })();
    </script>
    <button type="button" id="kds-mute" class="btn btn-ghost">Mute alerts</button>
</div>
