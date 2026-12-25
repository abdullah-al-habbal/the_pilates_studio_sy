{{-- resources/views/admin/operations/partials/tab-reports.blade.php: filled by public/js/operations/modules/insights.js --}}
@php($f = fn (string $key) => __("dashboard.pages.reports.filters.{$key}"))
@php($now = \App\Support\Time\StudioTime::now())
@php($input = 'mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-base dark:border-slate-700 dark:bg-slate-900')
<div class="@container space-y-4">
    <h2 class="text-2xl font-bold">{{ __('dashboard.pages.reports.title') }}</h2>
    <form id="report-filters" class="glass-card space-y-4 rounded-2xl p-4">
        <fieldset class="flex flex-wrap gap-2">
            <legend class="sr-only">{{ __('dashboard.operations_ui.insights.period') }}</legend>
            @foreach (\App\Services\Reports\BusinessReportService::PERIODS as $period)
                <label class="cursor-pointer rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-medium has-checked:border-primary-600 has-checked:bg-primary-600 has-checked:text-white has-focus-visible:outline-2 dark:border-slate-700">
                    <input type="radio" name="period" value="{{ $period }}" class="sr-only" @checked($period === 'daily')>
                    {{ $f($period) }}
                </label>
            @endforeach
        </fieldset>
        <div class="grid gap-3 @lg:grid-cols-2">
            <label data-period="daily" class="text-sm font-medium">{{ $f('select_date') }}
                <input type="date" name="date" value="{{ $now->toDateString() }}" max="{{ $now->toDateString() }}" class="{{ $input }}">
            </label>
            <label data-period="monthly" class="text-sm font-medium" hidden>{{ $f('select_month') }}
                <input type="month" name="month" value="{{ $now->format('Y-m') }}" max="{{ $now->format('Y-m') }}" class="{{ $input }}">
            </label>
            <label data-period="yearly" class="text-sm font-medium" hidden>{{ $f('select_year') }}
                <select name="year" class="{{ $input }}">
                    @foreach (range($now->year, $now->year - 5) as $year)
                        <option value="{{ $year }}">{{ $year }}</option>
                    @endforeach
                </select>
            </label>
            <label data-period="custom" class="text-sm font-medium" hidden>{{ $f('start_date') }}
                <input type="date" name="from" max="{{ $now->toDateString() }}" class="{{ $input }}">
            </label>
            <label data-period="custom" class="text-sm font-medium" hidden>{{ $f('end_date') }}
                <input type="date" name="to" max="{{ $now->toDateString() }}" class="{{ $input }}">
            </label>
        </div>
        <fieldset>
            <legend class="text-sm font-medium">{{ __('dashboard.pages.reports.filter_by_currency') }}</legend>
            <div class="mt-2 flex flex-wrap gap-x-5 gap-y-2">
                @foreach (app(\App\Services\Currency\CurrencyService::class)->getReportCurrencies() as $currency)
                    <label class="flex items-center gap-2 py-1 text-sm">
                        <input type="checkbox" name="currencies[]" value="{{ $currency->code }}" class="size-5" checked>
                        {{ $currency->code }} {{ $currency->symbol }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="convert" value="1" class="size-5">
            <span>{{ __('dashboard.pages.reports.show_converted', ['code' => config('currency.base_currency')]) }}
                <span class="block text-xs text-slate-500">{{ __('dashboard.pages.reports.historical_rate_hint') }}</span>
            </span>
        </label>
    </form>
    <div id="report-body">
        <p class="glass-card rounded-2xl p-8 text-center text-slate-500">{{ __('dashboard.operations_ui.records.loading') }}</p>
    </div>
</div>
