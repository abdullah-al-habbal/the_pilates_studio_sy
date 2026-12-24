{{-- resources/views/admin/operations/partials/tab-overview.blade.php: filled by public/js/operations/modules/insights.js --}}
<div class="@container space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-2xl font-bold">{{ __('dashboard.operations_ui.insights.overview') }}</h2>
        <div class="flex flex-wrap gap-2">
            <a href="/admin/scheduler" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-medium dark:border-slate-700">{{ __('dashboard.navigation.scheduler') }}</a>
            <button type="button" data-refresh class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-medium dark:border-slate-700">{{ __('dashboard.operations_ui.insights.refresh') }}</button>
        </div>
    </div>
    <div id="overview-body" aria-live="off">
        <p class="glass-card rounded-2xl p-8 text-center text-slate-500">{{ __('dashboard.operations_ui.records.loading') }}</p>
    </div>
</div>
