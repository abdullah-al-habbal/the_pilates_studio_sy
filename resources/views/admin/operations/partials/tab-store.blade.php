{{-- resources/views/admin/operations/partials/tab-store.blade.php: filled by public/js/operations/modules/store.js --}}
@php($t = fn (string $key) => __("dashboard.operations_ui.store.{$key}"))
@php($common = fn (string $key) => __("dashboard.operations_ui.records.{$key}"))
<div class="space-y-4">
    <div class="min-w-0 space-y-1">
        <h2 class="text-2xl font-bold tracking-tight">{{ $t('title') }}</h2>
        <p class="text-slate-600 dark:text-slate-300">{{ $t('description') }}</p>
    </div>
    <search class="block w-full sm:max-w-md">
        <label for="store-search" class="mb-1 block text-sm font-semibold">{{ $common('search') }}</label>
        <input id="store-search" type="search" enterkeyhint="search" autocomplete="off" maxlength="100" dir="auto"
            class="w-full min-h-11 rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-base">
    </search>
    <p id="store-summary" role="status" class="text-sm text-slate-600 dark:text-slate-300"></p>
    <div id="store-grid" class="grid grid-cols-1 gap-4 aria-busy:opacity-60 md:grid-cols-2 xl:grid-cols-3"></div>
    <nav id="store-pages" aria-label="{{ $common('pages') }}" class="flex flex-wrap items-center justify-center gap-3"></nav>
</div>
