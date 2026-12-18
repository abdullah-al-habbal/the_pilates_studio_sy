{{-- resources/views/admin/operations/partials/tab-settings.blade.php: filled by public/js/operations/modules/settings.js --}}
<div class="space-y-6 animate-in fade-in slide-in-from-bottom-4 duration-500">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="space-y-1">
            <h2 class="text-2xl font-bold tracking-tight">{{ __('dashboard.operations_ui.settings.title') }}</h2>
            <p class="text-slate-500 dark:text-slate-400">{{ __('dashboard.operations_ui.settings.description') }}</p>
        </div>
        <search class="block w-full md:w-80">
            <label for="settings-search" class="mb-1 block text-sm font-semibold">{{ __('dashboard.operations_ui.settings.search') }}</label>
            <input id="settings-search" type="search" enterkeyhint="search" autocomplete="off" placeholder="{{ __('dashboard.operations_ui.settings.search_placeholder') }}"
                class="w-full rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-4 py-3 text-base outline-none focus:ring-2 focus:ring-primary-500">
        </search>
    </div>
    <div id="settings-missing"></div>
    <p id="settings-status" role="status" class="sr-only"></p>
    <div class="grid gap-6 xl:grid-cols-[15rem_minmax(0,1fr)] items-start">
        <nav id="settings-groups" aria-label="{{ __('dashboard.operations_ui.settings.groups_label') }}" class="flex flex-wrap gap-2 xl:flex-col"></nav>
        <div id="settings-list" class="space-y-6 min-w-0">
            <p class="glass-card rounded-2xl p-8 text-center text-slate-500">{{ __('dashboard.operations_ui.settings.loading') }}</p>
        </div>
    </div>
</div>
