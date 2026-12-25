{{-- One entry of the menu. A narrow menu shows only the icon: the text stays for screen readers and as a tooltip. --}}
@props(['key', 'label', 'records' => false, 'href' => null, 'action' => null, 'badge' => null, 'badgeTitle' => null, 'tone' => 'warning'])
@php($tag = $href ? 'a' : 'button')
<li>
    <{{ $tag }} @if ($href) href="{{ $href }}" @else type="button" @endif
        @if ($action) data-action="{{ $action }}" aria-haspopup="dialog" @elseif (! $href) data-tab="{{ $key }}" @endif @if ($records) data-records @endif
        title="{{ $label }}" class="nav-item">
        <x-operations.icon :name="$key" />
        <span data-nav-label class="min-w-0 break-words">{{ $label }}</span>
        @if ($badge !== null && $badge !== '')
            <span data-nav-badge class="badge ms-auto shrink-0" data-tone="{{ $tone }}" @if ($badgeTitle) title="{{ $badgeTitle }}" @endif>{{ $badge }}@if ($badgeTitle)<span class="sr-only"> {{ $badgeTitle }}</span>@endif</span>
        @endif
    </{{ $tag }}>
</li>
