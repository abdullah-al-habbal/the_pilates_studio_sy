{{-- One entry of the menu. A narrow menu shows only the icon: the text stays for screen readers and as a tooltip. --}}
@props(['key', 'label', 'records' => false, 'href' => null, 'action' => null, 'badge' => null, 'badgeTitle' => null, 'tone' => 'amber'])
@php
    $icon = [
        'scheduler' => 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z',
        'overview' => 'M4 13h6V4H4v9zm10 7h6v-9h-6v9zM4 20h6v-3H4v3zm10-13h6V4h-6v3z',
        'reports' => 'M5 20V10m7 10V4m7 16v-7',
        'clients' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z',
        'store' => 'M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z',
        'finance' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'classes' => 'M12 6.253v11.494m-9-5.747h18M5.636 5.636l12.728 12.728M18.364 5.636L5.636 18.364',
        'notifications' => 'M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 11-6 0h6z',
        'rates' => 'M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4',
        'approvals' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
        'testimonials' => 'M8 10h8M8 14h5m8-2a9 9 0 01-13.3 7.9L3 21l1.1-4.7A9 9 0 1121 12z',
        'settings' => 'M4 6h10m4 0h2M4 12h2m4 0h10M4 18h8m4 0h4M16 4v4M8 10v4M14 16v4',
        'static-pages' => 'M7 3h7l5 5v13H7a2 2 0 01-2-2V5a2 2 0 012-2zm7 0v5h5M9 13h6M9 17h6',
        'instructors' => 'M12 12a4 4 0 100-8 4 4 0 000 8zm-7 9a7 7 0 0114 0M16 5l2 2 4-4',
        'booking-sessions' => 'M5 5h14v14H5zM9 12l2 2 4-4',
        'waitlist' => 'M12 7v5l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z',
        'class-categories' => 'M4 5h6v6H4zM14 5h6v6h-6zM4 15h6v4H4zM14 15h6v4h-6z',
        'bookings' => 'M4 6h16v4a2 2 0 000 4v4H4v-4a2 2 0 000-4V6zm9 0v12',
        'packages' => 'M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3zm0 9l8-4.5M12 12v9m0-9L4 7.5',
        'store-orders' => 'M3 4h2l2.4 11h10.2L20 7H6M9 20h.01M17 20h.01',
        'store-items' => 'M7 7h.01M3 5v6l9.5 9.5 7-7L10 4H4a1 1 0 00-1 1z',
        'merchandise-categories' => 'M4 6h16M4 12h10M4 18h6',
        'users' => 'M9 11a4 4 0 100-8 4 4 0 000 8zm-7 9a7 7 0 0114 0M17 11a3 3 0 100-6m5 15a5 5 0 00-5-5',
        'sent-notifications' => 'M4 5h16v14H4zM4 6l8 7 8-7',
        'currencies' => 'M15 9a6 6 0 11-6-6 6 6 0 016 6zm0 0a6 6 0 11-6 6',
        'notification-templates' => 'M4 4h16v5H4zM4 13h7v7H4zM15 13h5M15 17h5',
        'languages' => 'M3 12h18M12 3a14 14 0 010 18M12 3a14 14 0 000 18M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'recurrence-patterns' => 'M4 11a8 8 0 0114-5l2 2m0-5v5h-5M20 13a8 8 0 01-14 5l-2-2m0 5v-5h5',
    ][$key] ?? 'M5 12h14';
    $tones = [
        'amber' => 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200',
        'emerald' => 'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-200',
        'primary' => 'bg-primary-100 text-primary-900 dark:bg-primary-900/40 dark:text-primary-200',
    ];
    $tag = $href ? 'a' : 'button';
@endphp
<li>
    <{{ $tag }} @if ($href) href="{{ $href }}" @else type="button" @endif
        @if ($action) data-action="{{ $action }}" aria-haspopup="dialog" @elseif (! $href) data-tab="{{ $key }}" @endif @if ($records) data-records @endif
        title="{{ $label }}" class="ops-nav-item">
        <svg class="size-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $icon }}" />
        </svg>
        <span data-nav-label class="min-w-0 break-words">{{ $label }}</span>
        @if ($badge !== null && $badge !== '')
            <span data-nav-badge class="ms-auto shrink-0 rounded-full px-2 text-xs font-bold {{ $tones[$tone] }}" @if ($badgeTitle) title="{{ $badgeTitle }}" @endif>{{ $badge }}@if ($badgeTitle)<span class="sr-only"> {{ $badgeTitle }}</span>@endif</span>
        @endif
    </{{ $tag }}>
</li>
