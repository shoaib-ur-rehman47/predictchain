<section class="card-hard p-5" aria-label="Daily close">
    <h2 class="font-display text-2xl uppercase">Daily close</h2>

    @if ($notice)<p class="mt-3 border-[3px] border-predictchain-charcoal bg-predictchain-mustard px-4 py-3 font-bold" role="status">{{ $notice }}</p>@endif
    @if ($error)<p class="mt-3 border-[3px] border-predictchain-red bg-predictchain-red/10 px-4 py-3 font-bold" role="alert">{{ $error }}</p>@endif

    @if ($shift === null)
        <p class="mt-3 text-sm text-predictchain-charcoal/70">No open shift. Open one with your starting float to begin selling.</p>
        <div class="mt-3">
            <label class="label-hard" for="open-float">Opening float (paisa)</label>
            <input id="open-float" type="number" min="0" wire:model="openingCashMinor" class="input-hard" placeholder="e.g. 500000 = Rs 5,000">
            @error('openingCashMinor')<p class="mt-1 text-sm font-bold text-predictchain-red">{{ $message }}</p>@enderror
            <button type="button" class="btn btn-primary mt-3 w-full" wire:click="openShift">Open shift</button>
        </div>
    @else
        <dl class="mt-3 space-y-1 text-sm">
            <div class="flex justify-between"><dt>Opened</dt><dd class="font-bold">{{ $shift->opened_at->format('h:i A') }}</dd></div>
            <div class="flex justify-between"><dt>Opening float</dt><dd><x-price :amount="$shift->opening_cash_minor" /></dd></div>
            <div class="flex justify-between"><dt>Cash sales</dt><dd><x-price :amount="$summary['cash_sales_minor']" /></dd></div>
            <div class="flex justify-between"><dt>Orders taken</dt><dd class="font-bold">{{ $summary['orders_count'] }}</dd></div>
            <div class="flex justify-between border-t-[3px] border-predictchain-charcoal pt-2 font-display text-lg uppercase"><dt>Expected cash</dt><dd><x-price :amount="$expectedCashMinor" /></dd></div>
        </dl>

        <div class="mt-4 space-y-3">
            <div>
                <label class="label-hard" for="counted-cash">Counted cash (paisa)</label>
                <input id="counted-cash" type="number" min="0" wire:model="countedCashMinor" class="input-hard" placeholder="Count the drawer, enter the total">
                @error('countedCashMinor')<p class="mt-1 text-sm font-bold text-predictchain-red">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label-hard" for="close-note">Note (required if counted ≠ expected)</label>
                <input id="close-note" type="text" wire:model="closeNote" class="input-hard" placeholder="e.g. Rs 200 short — customer paid short">
            </div>
            <button type="button" class="btn btn-primary w-full" wire:click="closeShift">Close shift</button>
        </div>
    @endif
</section>
