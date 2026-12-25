{{-- resources/views/admin/operations/partials/tab-classes.blade.php: filled by public/js/operations/modules/classes.js --}}
@php($t = fn (string $key) => __("dashboard.operations_ui.classes.{$key}"))
@php($common = fn (string $key) => __("dashboard.operations_ui.records.{$key}"))
<div class="@container space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 space-y-1">
            <h2 class="text-2xl font-bold tracking-tight">{{ $t('title') }}</h2>
            <p class="text-slate-600 dark:text-slate-300">{{ $t('description') }}</p>
        </div>
        <button type="button" id="classes-create-button" class="inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2 text-sm font-bold bg-primary-600 text-white hover:bg-primary-700 max-sm:w-full"><span aria-hidden="true">+</span>&nbsp;{{ $t('create') }}</button>
    </div>
    <search id="classes-filter-bar" class="block space-y-3">
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-0 flex-1 basis-60 @xl:max-w-sm">
                <label for="classes-search" class="mb-1 block text-sm font-semibold">{{ $common('search') }}</label>
                <input id="classes-search" type="search" enterkeyhint="search" autocomplete="off" maxlength="100" dir="auto"
                    class="w-full min-h-11 rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-base">
            </div>
            <div class="w-48 max-w-full max-@sm:w-full"><label class="grid gap-1 text-sm font-semibold">{{ $t('table_status') }}
                <select id="classes-status-filter" class="w-full min-h-11 rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-base"></select>
            </label></div>
            <div class="w-48 max-w-full max-@sm:w-full"><label class="grid gap-1 text-sm font-semibold">{{ $t('sort') }}
                <select id="classes-sort" class="w-full min-h-11 rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-base">
                    @foreach (['newest', 'oldest', 'title', 'instructor', 'start_date', 'start_time', 'spots', 'status'] as $sort)
                        <option value="{{ $sort }}">{{ $t("sorts.{$sort}") }}</option>
                    @endforeach
                </select>
            </label></div>
            <button type="button" data-filters-toggle aria-expanded="false" aria-controls="classes-filters" class="inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2 text-sm font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700">{{ $common('filters') }}</button>
            <button type="button" data-filters-reset hidden class="min-h-11 rounded-xl px-4 py-2 text-sm font-semibold underline">{{ $common('reset') }}</button>
        </div>
        <div id="classes-filters" hidden class="glass-card grid gap-4 rounded-2xl p-4 @md:grid-cols-2 @4xl:grid-cols-4">
            <label class="grid gap-1 text-sm font-semibold">{{ $t('instructor') }}
                <select id="classes-instructor-filter" class="w-full min-h-11 rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-base"></select>
            </label>
            <label class="grid gap-1 text-sm font-semibold">{{ $t('category') }}
                <select id="classes-category-filter" class="w-full min-h-11 rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-base"></select>
            </label>
            <label class="grid gap-1 text-sm font-semibold">{{ $common('deleted_filter') }}
                <select id="classes-scope-filter" class="w-full min-h-11 rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-base">
                    @foreach (['active', 'all', 'trashed'] as $scope)
                        <option value="{{ $scope }}">{{ $t("scope_{$scope}") }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 text-sm font-semibold">{{ $t('upcoming_filter') }}
                <select id="classes-upcoming-filter" class="w-full min-h-11 rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-base">
                    <option value="">{{ $t('upcoming_any') }}</option>
                    <option value="yes">{{ $t('upcoming_yes') }}</option>
                    <option value="no">{{ $t('upcoming_no') }}</option>
                </select>
            </label>
        </div>
    </search>
    <p id="classes-summary" role="status" class="text-sm text-slate-600 dark:text-slate-300"></p>
    <div id="classes-list" class="space-y-3">
        <div id="classes-bulk"></div>
        <div class="glass-card ops-table-box rounded-2xl">
            <table class="ops-table">
                <caption class="sr-only">{{ $t('title') }}</caption>
                <thead>
                    <tr>
                        @foreach (['class', 'schedule', 'capacity', 'status'] as $column)
                            <th scope="col">{{ $t("table_{$column}") }}</th>
                        @endforeach
                        <th scope="col" class="ops-end">{{ $t('table_actions') }}</th>
                    </tr>
                </thead>
                <tbody id="classes-table-body" class="aria-busy:opacity-60">
                    <tr><td colspan="5" class="!py-12 text-slate-600 dark:text-slate-300">{{ $t('loading') }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>
    <nav id="classes-pagination" aria-label="{{ $common('pages') }}" class="flex flex-wrap items-center justify-center gap-3"></nav>
</div>
