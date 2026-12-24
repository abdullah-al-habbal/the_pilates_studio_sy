{{-- resources/views/admin/operations/partials/alerts-menu.blade.php: the bell. Filled and refreshed by modules/alerts.js. --}}
<details id="alerts-menu" class="sm:relative" data-header-menu>
    <summary class="relative list-none cursor-pointer select-none rounded-lg p-2 transition-colors hover:bg-slate-100 dark:hover:bg-slate-800">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M15 17h5l-1.4-1.4a2 2 0 01-.6-1.4V11a6 6 0 10-12 0v3.200a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 11-6 0" />
        </svg>
        <span class="sr-only">{{ __('dashboard.operations_ui.alerts.title') }}</span>
        <span id="alerts-count" hidden
            class="absolute -top-1 -end-1 min-w-5 rounded-full bg-rose-600 px-1 text-center text-xs font-bold leading-5 text-white"></span>
    </summary>
    <div class="absolute end-0 z-50 mt-2 w-96 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl max-sm:inset-x-3 max-sm:w-auto dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center gap-3 border-b border-slate-200 px-4 py-3 text-sm dark:border-slate-800">
            <p class="font-bold">{{ __('dashboard.operations_ui.alerts.title') }}</p>
            <button type="button" data-alerts-read hidden class="ms-auto font-medium text-primary-700 hover:underline dark:text-primary-400">{{ __('dashboard.operations_ui.alerts.mark_read') }}</button>
            <button type="button" data-alerts-clear hidden class="font-medium text-slate-600 hover:underline dark:text-slate-300">{{ __('dashboard.operations_ui.alerts.clear') }}</button>
        </div>
        <ul id="alerts-list" class="max-h-96 divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800"></ul>
        <p id="alerts-empty" class="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-400">{{ __('dashboard.operations_ui.alerts.empty') }}</p>
    </div>
</details>
