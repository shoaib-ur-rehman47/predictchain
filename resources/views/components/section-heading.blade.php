@props(['kicker' => null, 'title'])

<div class="mb-8">
    @if ($kicker)
        <p class="mb-3 flex items-center gap-3 text-xs font-extrabold tracking-[0.25em] text-amber uppercase"><span class="h-px w-8 bg-amber" aria-hidden="true"></span>{{ $kicker }}</p>
    @endif
    <h2 class="font-display text-3xl sm:text-4xl">{{ $title }}</h2>
    @if (trim($slot) !== '')
        <p class="mt-2 max-w-2xl text-base leading-relaxed text-muted">{{ $slot }}</p>
    @endif
</div>
