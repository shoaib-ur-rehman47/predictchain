{{-- Shared filter header for report pages. Expects $title, $from, $to, $branches, $branchId. --}}
<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="font-display text-4xl uppercase leading-none">{{ $title }}</h1>
        <p class="mt-1 text-sm font-semibold text-predictchain-charcoal/70">{{ $from->format('j M Y') }} → {{ $to->format('j M Y') }} · All figures exclude cancelled, voided, and refunded orders.</p>
    </div>
    <form method="GET" class="flex flex-wrap gap-2" aria-label="Report filters">
        <label class="text-xs font-extrabold uppercase">From <input type="date" name="from" value="{{ $from->format('Y-m-d') }}" class="input-hard !w-auto !min-h-10"></label>
        <label class="text-xs font-extrabold uppercase">To <input type="date" name="to" value="{{ $to->format('Y-m-d') }}" class="input-hard !w-auto !min-h-10"></label>
        <label class="text-xs font-extrabold uppercase">Branch
            <select name="branch_id" class="input-hard !w-auto !min-h-10">
                <option value="">All branches</option>
                @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected((int) $branchId === $branch->id)>{{ $branch->name }}</option>@endforeach
            </select>
        </label>
        <button type="submit" class="btn btn-primary !min-h-10">Apply</button>
    </form>
</div>
