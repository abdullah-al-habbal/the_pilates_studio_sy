{{-- resources/views/admin/operations/partials/tab-approvals.blade.php: filled by public/js/operations/modules/approvals.js --}}
@php($t = fn (string $key) => __("dashboard.operations_ui.approvals.{$key}"))
@php($common = fn (string $key) => __("dashboard.operations_ui.records.{$key}"))
<div class="space-y-4">
    <div class="min-w-0 space-y-1">
        <h2 class="text-2xl font-bold tracking-tight">{{ $t('title') }}</h2>
        <p class="text-slate-600 dark:text-slate-300">{{ $t('description') }}</p>
    </div>
    <search class="block w-full sm:max-w-md">
        <label for="approvals-search" class="mb-1 block text-sm font-semibold">{{ $t('search') }}</label>
        <input id="approvals-search" type="search" enterkeyhint="search" autocomplete="off" maxlength="100" dir="auto"
            class="w-full min-h-11 rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-base">
    </search>
    <p id="approvals-summary" role="status" class="text-sm text-slate-600 dark:text-slate-300"></p>
    <div id="approvals-container" class="aria-busy:opacity-60">
        <p class="glass-card rounded-2xl p-8 text-center text-slate-600 dark:text-slate-300">{{ $t('loading') }}</p>
    </div>
    <nav id="approvals-pages" aria-label="{{ $common('pages') }}" class="flex flex-wrap items-center justify-center gap-3"></nav>
</div>
