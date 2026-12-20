@props(['title', 'actionLabel' => null, 'actionUrl' => null])

<div class="card-hard mx-auto max-w-xl px-6 py-10 text-center" role="status">
    <p class="font-display text-3xl tracking-wide">{{ $title }}</p>
    <div class="mt-3 text-sm leading-relaxed text-muted">{{ $slot }}</div>
    @if ($actionLabel && $actionUrl)
        <a href="{{ $actionUrl }}" class="btn btn-primary mt-6">{{ $actionLabel }}</a>
    @endif
</div>
