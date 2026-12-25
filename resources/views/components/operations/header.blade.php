{{-- The bar on top of every panel page. The slots hold what only some pages have. --}}
@props(['href' => null, 'links' => null])
<header class="sticky top-0 z-50 flex items-center justify-between gap-2 border-b border-line bg-surface px-3 py-3 sm:px-6">
    <div class="flex items-center gap-3">
        <span aria-hidden="true" class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-accent text-xl font-bold text-white">P</span>
        <h1 class="text-xl font-bold tracking-tight max-sm:sr-only">
            @if ($href)
                <a href="{{ $href }}">{{ __('dashboard.navigation.groups.operations') }}</a>
            @else
                {{ __('dashboard.navigation.groups.operations') }}
            @endif
        </h1>
        {{ $links }}
    </div>
    <div class="flex items-center sm:gap-2">
        {{ $slot }}
    </div>
</header>
