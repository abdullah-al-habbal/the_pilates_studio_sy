{{-- The top of every page: where it leads back to, its name, what it is for, and its main actions (the slot). --}}
@props(['title', 'description' => null, 'back' => null, 'backLabel' => null])
<div class="flex flex-wrap items-start justify-between gap-4">
    <div class="min-w-0 space-y-1">
        @if ($back)
            <a href="{{ $back }}" class="link link-back">{{ $backLabel }}</a>
        @endif
        <h2 class="page-title">{{ $title }}</h2>
        @if ($description)
            <p class="text-muted">{{ $description }}</p>
        @endif
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2 max-sm:w-full max-sm:*:flex-1">{{ $slot }}</div>
    @endif
</div>
