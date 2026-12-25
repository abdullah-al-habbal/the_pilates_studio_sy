{{-- resources/views/admin/operations/partials/tab-clients.blade.php: filled by public/js/operations/modules/clients.js --}}
@php($t = fn (string $key) => __("dashboard.operations_ui.clients.{$key}"))
@php($common = fn (string $key) => __("dashboard.operations_ui.records.{$key}"))
<div class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 space-y-1">
            <h2 class="text-2xl font-bold tracking-tight">{{ $t('title') }}</h2>
            <p class="text-slate-600 dark:text-slate-300">{{ $t('description') }}</p>
        </div>
        <button type="button" onclick="window.showCreateClient()" class="inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2 text-sm font-bold bg-primary-600 text-white hover:bg-primary-700 max-sm:w-full"><span aria-hidden="true">+</span>&nbsp;{{ $t('add_client_button') }}</button>
    </div>
    <search class="block w-full sm:max-w-md">
        <label for="client-search" class="mb-1 block text-sm font-semibold">{{ $common('search') }}</label>
        <input id="client-search" type="search" enterkeyhint="search" autocomplete="off" maxlength="100" dir="auto" placeholder="{{ $t('search_placeholder') }}"
            class="w-full min-h-11 rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-base">
    </search>
    <div id="client-filter-pills" role="group" aria-label="{{ $common('filters') }}" class="flex flex-wrap gap-2">
        @foreach (['best_user', 'most_active_booking', 'best_seller', 'most_attended'] as $filter)
            <button type="button" data-filter="{{ $filter }}" aria-pressed="false" class="inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2 text-sm font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 aria-pressed:bg-primary-600 aria-pressed:text-white">{{ $t("stats_{$filter}") }}</button>
        @endforeach
    </div>
    <p id="client-summary" role="status" class="text-sm text-slate-600 dark:text-slate-300"></p>
    <div class="glass-card ops-table-box rounded-2xl">
        <table class="ops-table">
            <caption class="sr-only">{{ $t('title') }}</caption>
            <thead>
                <tr>
                    @foreach (['client', 'phone', 'status', 'current_package', 'sessions'] as $column)
                        <th scope="col">{{ $t("table_{$column}") }}</th>
                    @endforeach
                    <th scope="col" class="ops-end">{{ $t('table_actions') }}</th>
                </tr>
            </thead>
            <tbody id="client-table-body" class="aria-busy:opacity-60"></tbody>
        </table>
    </div>
    <nav id="client-pagination" aria-label="{{ $common('pages') }}" class="flex flex-wrap items-center justify-center gap-3"></nav>
</div>
