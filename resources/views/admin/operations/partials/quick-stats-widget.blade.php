{{-- resources/views/admin/operations/partials/quick-stats-widget.blade.php: folded by default, one line above every screen. main.js remembers it. --}}
<details id="quick-stats-container" class="glass-card rounded-2xl">
    <summary class="flex min-h-11 cursor-pointer list-none items-center gap-2 px-4 py-2 text-sm font-bold text-primary-700 dark:text-primary-300 [&::-webkit-details-marker]:hidden">
        <svg class="size-4 shrink-0 transition-transform -rotate-90 rtl:rotate-90 in-open:rotate-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 9l6 6 6-6" />
        </svg>
        {{ __('dashboard.operations_ui.common.daily_snapshot') }}
    </summary>
    <div id="quick-stats-currency-list" class="grid gap-2 px-4 pb-4 sm:grid-cols-2 xl:grid-cols-4"></div>
</details>
