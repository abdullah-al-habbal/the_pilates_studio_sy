{{-- resources/views/admin/operations/partials/tab-testimonials.blade.php: filled by public/js/operations/modules/testimonials.js --}}
@php($t = fn (string $key) => __("dashboard.operations_ui.testimonials.{$key}"))
<div class="@container space-y-6 animate-in fade-in slide-in-from-bottom-4 duration-500">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 space-y-1">
            <h2 class="text-2xl font-bold tracking-tight">{{ $t('title') }}</h2>
            <p class="text-slate-500 dark:text-slate-400">{{ $t('description') }}</p>
        </div>
        <button type="button" data-testimonial-add
            class="w-full @md:w-auto min-h-11 rounded-xl bg-primary-600 px-5 py-3 text-sm font-bold text-white hover:bg-primary-700">
            <span aria-hidden="true">+</span> {{ $t('add') }}
        </button>
    </div>
    <div class="flex flex-col gap-3 @xl:flex-row @xl:items-end @xl:justify-between">
        <search class="block w-full @xl:max-w-sm">
            <label for="testimonials-search" class="mb-1 block text-sm font-semibold">{{ $t('search') }}</label>
            <input id="testimonials-search" type="search" enterkeyhint="search" autocomplete="off" maxlength="100" dir="auto" placeholder="{{ $t('search_placeholder') }}"
                class="w-full rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-4 py-3 text-base outline-none focus:ring-2 focus:ring-primary-500">
        </search>
        <div class="flex flex-wrap items-end gap-3">
        <div role="group" aria-label="{{ $t('filter_label') }}" class="flex flex-wrap gap-2">
            @foreach (['all', 'shown', 'hidden'] as $status)
                <button type="button" data-testimonial-status="{{ $status }}" aria-pressed="{{ $status === 'all' ? 'true' : 'false' }}"
                    class="min-h-11 rounded-xl px-4 py-2 text-sm font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 aria-pressed:bg-primary-600 aria-pressed:text-white">{{ $t("filter_{$status}") }}</button>
            @endforeach
        </div>
            <label class="flex items-center gap-2 text-sm font-semibold">{{ $t('sort_label') }}
                <select id="testimonials-sort" class="min-h-11 rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-base">
                    @foreach (['order', 'newest', 'oldest'] as $sort)
                        <option value="{{ $sort }}">{{ $t("sort_{$sort}") }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </div>
    <p id="testimonials-summary" role="status" class="text-sm text-slate-500 dark:text-slate-400"></p>
    <div id="testimonials-bulk"></div>
    <div id="testimonials-list" class="space-y-3 aria-busy:opacity-60">
        <p class="glass-card rounded-2xl p-8 text-center text-slate-500">{{ $t('loading') }}</p>
    </div>
    <nav id="testimonials-pages" aria-label="{{ $t('pages') }}" class="flex flex-wrap items-center justify-center gap-3"></nav>
</div>
