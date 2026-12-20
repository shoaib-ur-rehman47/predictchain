<div>
    @if ($order === null)
        <form wire:submit.prevent="lookup" class="card-hard mx-auto max-w-xl p-6">
            <label class="label-hard" for="track-number">Order number</label>
            <input id="track-number" type="text" wire:model="orderNumber" placeholder="FB-20261207-0001" required
                   class="input-hard uppercase" autocomplete="off" @error('orderNumber') aria-invalid="true" @enderror>
            @error('orderNumber') <p class="mt-1 text-sm font-bold text-chilli-bright">{{ $message }}</p> @enderror

            <label class="label-hard mt-4" for="track-phone">Phone number used for the order</label>
            <input id="track-phone" type="tel" wire:model="phone" placeholder="03001234567" required
                   class="input-hard" autocomplete="tel" @error('phone') aria-invalid="true" @enderror>
            @error('phone') <p class="mt-1 text-sm font-bold text-chilli-bright">{{ $message }}</p> @enderror

            <button type="submit" wire:loading.attr="disabled" class="btn btn-primary mt-6 w-full">
                <span wire:loading.remove>Track my order</span>
                <span wire:loading>Looking it up…</span>
            </button>

            @if ($error)
                <p class="mt-4 border border-chilli-bright px-3 py-2 text-sm font-bold text-chilli-bright" role="alert">{{ $error }}</p>
            @endif
            <p class="mt-4 text-xs leading-relaxed text-muted">Your order number is on the confirmation page and in the SMS we sent. We ask for the phone number too, so a stranger with your order number cannot see your order.</p>
        </form>
    @else
        <div class="mx-auto max-w-3xl">
            @if ($notice)
                <p class="mb-4 border border-predictchain-leaf bg-surface px-4 py-3 font-bold" role="status">{{ $notice }}</p>
            @endif
            @if ($error)
                <p class="mb-4 border border-chilli-bright px-4 py-3 font-bold text-chilli-bright" role="alert">{{ $error }}</p>
            @endif

            <div class="card-hard p-6">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-extrabold tracking-wider uppercase">Order {{ $order->order_number }}</p>
                        <h2 class="mt-1 font-display text-3xl tracking-wide">{{ $this->statusLabel($order->status) }}</h2>
                        <p class="mt-1 text-sm text-muted">
                            {{ $order->branch?->name }} · {{ ucfirst($order->fulfillment->value) }} ·
                            placed {{ $order->created_at->timezone(config('predictchain.timezone'))->format('d M Y, h:i A') }}
                        </p>
                    </div>
                    <p class="font-display text-2xl"><x-price :amount="$order->total_minor" /></p>
                </div>

                @if ($order->status->value === 'pending_payment')
                    <p class="mt-4 border border-gold/40 bg-amber px-3 py-2 text-sm font-bold text-ink">Waiting for your payment — the kitchen starts as soon as it clears.</p>
                @elseif (! $order->status->isTerminal())
                    <ol class="mt-6 space-y-0" aria-label="Order progress">
                        @foreach (\App\Livewire\Public\OrderTracker::STEPS as $value => $label)
                            @php $idx = $this->stepIndex(); $stepIdx = array_search($value, array_keys(\App\Livewire\Public\OrderTracker::STEPS), true); @endphp
                            <li class="flex gap-3 pb-5" aria-current="{{ $stepIdx === $idx ? 'step' : 'false' }}">
                                <span @class(['flex h-8 w-8 shrink-0 items-center justify-center border border-gold/40 font-display text-base', 'bg-predictchain-leaf text-cream' => $stepIdx < $idx, 'bg-amber text-ink' => $stepIdx === $idx, 'bg-surface' => $stepIdx > $idx])>
                                    {{ $stepIdx < $idx ? '✓' : $stepIdx + 1 }}
                                </span>
                                <span class="pt-1 text-sm font-bold @if($stepIdx > $idx) text-muted @endif">{{ $label }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif

                <h3 class="mt-4 font-display text-xl tracking-wide">What you ordered</h3>
                <ul class="mt-2 divide-y-2 divide-gold/20">
                    @foreach ($order->items as $line)
                        <li class="flex justify-between gap-4 py-2 text-sm">
                            <span>{{ $line->quantity }} × {{ $line->name }}
                                @foreach ($line->addons as $addon) <span class="text-muted">+ {{ $addon->name }}</span> @endforeach
                            </span>
                            <span class="font-bold whitespace-nowrap"><x-price :amount="$line->line_total_minor" /></span>
                        </li>
                    @endforeach
                </ul>
                <dl class="mt-3 space-y-1 border-t-2 border-gold/40 pt-3 text-sm">
                    <div class="flex justify-between"><dt>Subtotal</dt><dd class="font-bold"><x-price :amount="$order->subtotal_minor" /></dd></div>
                    @if ($order->discount_minor > 0) <div class="flex justify-between"><dt>Discount</dt><dd class="font-bold">−<x-price :amount="$order->discount_minor" /></dd></div> @endif
                    <div class="flex justify-between"><dt>Tax</dt><dd class="font-bold"><x-price :amount="$order->tax_minor" /></dd></div>
                    @if ($order->delivery_fee_minor > 0) <div class="flex justify-between"><dt>Delivery</dt><dd class="font-bold"><x-price :amount="$order->delivery_fee_minor" /></dd></div> @endif
                    <div class="flex justify-between font-display text-xl"><dt>Total</dt><dd><x-price :amount="$order->total_minor" /></dd></div>
                </dl>

                <h3 class="mt-6 font-display text-xl tracking-wide">Timeline</h3>
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach ($order->statusHistory as $row)
                        <li class="flex justify-between gap-4">
                            <span>{{ $row->from_status ? ucfirst(str_replace('_', ' ', $row->from_status)).' → ' : '' }}{{ ucfirst(str_replace('_', ' ', $row->to_status)) }}{{ $row->note ? ' — '.$row->note : '' }}</span>
                            <span class="whitespace-nowrap text-muted">{{ $row->created_at->timezone(config('predictchain.timezone'))->format('h:i A') }}</span>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-6 flex flex-wrap gap-3">
                    @if ($order->isCancellable())
                        <button type="button" wire:click="cancel" wire:confirm="Cancel order {{ $order->order_number }}? The kitchen has not started it yet, so there is no charge."
                                class="btn btn-ghost">Cancel this order</button>
                    @endif
                    <a href="{{ route('menu') }}" class="btn btn-primary">Order again</a>
                </div>
            </div>
        </div>
    @endif
</div>
