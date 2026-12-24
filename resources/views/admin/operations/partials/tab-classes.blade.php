<div class="space-y-6 animate-in fade-in slide-in-from-bottom-4 duration-500">
    <div class="flex flex-wrap justify-between items-end gap-4">
        <div class="space-y-1">
            <h2 class="text-2xl font-bold tracking-tight">{{ __('dashboard.operations_ui.classes.title') }}</h2>
            <p class="text-slate-500">{{ __('dashboard.operations_ui.classes.description') }}</p>
        </div>
        <button type="button" id="classes-create-button"
            class="bg-primary-600 text-white px-5 py-3 rounded-xl font-bold text-sm hover:bg-primary-700 transition-colors">
            + {{ __('dashboard.operations_ui.classes.create') }}
        </button>
    </div>
    <div class="glass-card rounded-2xl p-4 grid grid-cols-1 md:grid-cols-4 lg:grid-cols-7 gap-3">
        <input id="classes-search" type="search" placeholder="{{ __('dashboard.operations_ui.classes.search') }}"
            class="md:col-span-2 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5 outline-none focus:ring-2 focus:ring-primary-500">
        <select id="classes-status-filter" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5"></select>
        <select id="classes-instructor-filter" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5"></select>
        <select id="classes-category-filter" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5"></select>
        <select id="classes-scope-filter" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5">
            <option value="active">{{ __('dashboard.operations_ui.classes.scope_active') }}</option>
            <option value="all">{{ __('dashboard.operations_ui.classes.scope_all') }}</option>
            <option value="trashed">{{ __('dashboard.operations_ui.classes.scope_trashed') }}</option>
        </select>
        <select id="classes-upcoming-filter" aria-label="{{ __('dashboard.operations_ui.classes.upcoming_filter') }}"
            class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5">
            <option value="">{{ __('dashboard.operations_ui.classes.upcoming_any') }}</option>
            <option value="yes">{{ __('dashboard.operations_ui.classes.upcoming_yes') }}</option>
            <option value="no">{{ __('dashboard.operations_ui.classes.upcoming_no') }}</option>
        </select>
        <select id="classes-sort" aria-label="{{ __('dashboard.operations_ui.classes.sort') }}"
            class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5">
            @foreach (['newest', 'oldest', 'title', 'instructor', 'start_date', 'start_time', 'spots', 'status'] as $sort)
                <option value="{{ $sort }}">{{ __("dashboard.operations_ui.classes.sorts.{$sort}") }}</option>
            @endforeach
        </select>
        <select id="classes-per-page" aria-label="{{ __('dashboard.operations_ui.classes.per_page') }}"
            class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-2.5">
            <option value="10">10 {{ __('dashboard.operations_ui.classes.per_page') }}</option>
            <option value="20" selected>20 {{ __('dashboard.operations_ui.classes.per_page') }}</option>
            <option value="50">50 {{ __('dashboard.operations_ui.classes.per_page') }}</option>
        </select>
    </div>
    <div id="classes-bulk" hidden class="glass-card rounded-2xl p-3 flex flex-wrap items-center gap-2">
        <span id="classes-bulk-count" role="status" class="me-auto text-sm font-bold"></span>
        <button type="button" data-classes-bulk="restore" class="rounded-xl border px-4 py-2 text-sm font-bold text-emerald-700 dark:text-emerald-400">{{ __('dashboard.operations_ui.classes.restore') }}</button>
        <button type="button" data-classes-bulk="delete" class="rounded-xl border px-4 py-2 text-sm font-bold text-rose-700 dark:text-rose-400">{{ __('dashboard.operations_ui.classes.delete') }}</button>
        <button type="button" data-classes-bulk="force" class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-bold text-white">{{ __('dashboard.operations_ui.classes.force_delete') }}</button>
    </div>
    <div class="glass-card rounded-2xl overflow-x-auto shadow-sm">
        <table class="w-full text-left min-w-[760px]">
            <thead><tr class="bg-slate-50/50 dark:bg-slate-800/50 border-b border-slate-200 dark:border-slate-800">
                <th class="ps-5 py-4 w-8"><input type="checkbox" id="classes-select-all" aria-label="{{ __('dashboard.operations_ui.classes.select_all') }}" class="h-5 w-5 accent-primary-600"></th>
                <th class="px-5 py-4 text-xs font-bold text-slate-500 uppercase">{{ __('dashboard.operations_ui.classes.table_class') }}</th>
                <th class="px-5 py-4 text-xs font-bold text-slate-500 uppercase">{{ __('dashboard.operations_ui.classes.table_schedule') }}</th>
                <th class="px-5 py-4 text-xs font-bold text-slate-500 uppercase">{{ __('dashboard.operations_ui.classes.table_capacity') }}</th>
                <th class="px-5 py-4 text-xs font-bold text-slate-500 uppercase">{{ __('dashboard.operations_ui.classes.table_status') }}</th>
                <th class="px-5 py-4 text-xs font-bold text-slate-500 uppercase text-right">{{ __('dashboard.operations_ui.classes.table_actions') }}</th>
            </tr></thead>
            <tbody id="classes-table-body"></tbody>
        </table>
        <div id="classes-pagination" class="px-5 py-4 border-t border-slate-200 dark:border-slate-800 flex justify-between items-center"></div>
    </div>
</div>
