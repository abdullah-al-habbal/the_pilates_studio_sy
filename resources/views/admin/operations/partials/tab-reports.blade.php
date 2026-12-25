{{-- Filled by public/js/operations/modules/insights.js --}}
@php($f = fn (string $key) => __("dashboard.pages.reports.filters.{$key}"))
@php($now = \App\Support\Time\StudioTime::now())
<div class="space-y-4">
    <x-operations.page-header :title="__('dashboard.operations_ui.insights.reports')" />
    <form id="report-filters" class="card space-y-4">
        <fieldset class="flex flex-wrap gap-2">
            <legend class="sr-only">{{ __('dashboard.operations_ui.insights.period') }}</legend>
            @foreach (\App\Services\Reports\BusinessReportService::PERIODS as $period)
                <label class="btn has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-(--focus)">
                    <input type="radio" data-param="period" name="period" value="{{ $period }}" class="sr-only" @checked($period === 'daily')>
                    {{ $f($period) }}
                </label>
            @endforeach
        </fieldset>
        <div class="grid gap-3 @lg:grid-cols-2">
            <label data-period="daily" class="label">{{ $f('select_date') }}
                <input type="text" data-operations-picker="date" data-param="date" name="date" value="{{ $now->toDateString() }}" data-max-date="{{ $now->toDateString() }}" class="input">
            </label>
            <label data-period="monthly" class="label" hidden>{{ $f('select_month') }}
                <input type="month" data-param="month" name="month" value="{{ $now->format('Y-m') }}" max="{{ $now->format('Y-m') }}" class="input">
            </label>
            <label data-period="yearly" class="label" hidden>{{ $f('select_year') }}
                <select data-param="year" name="year" class="input">
                    @foreach (range($now->year, $now->year - 5) as $year)
                        <option value="{{ $year }}">{{ $year }}</option>
                    @endforeach
                </select>
            </label>
            @foreach (['from' => 'start_date', 'to' => 'end_date'] as $name => $text)
                <label data-period="custom" class="label" hidden>{{ $f($text) }}
                    <input type="text" data-operations-picker="date" data-param="{{ $name }}" name="{{ $name }}" data-max-date="{{ $now->toDateString() }}" class="input">
                </label>
            @endforeach
        </div>
        <fieldset>
            <legend class="label">{{ __('dashboard.pages.reports.filter_by_currency') }}</legend>
            <div class="flex flex-wrap gap-x-5">
                @foreach (app(\App\Services\Currency\CurrencyService::class)->getReportCurrencies() as $currency)
                    <label class="check-row">
                        <input type="checkbox" data-param="currencies" name="currencies[]" value="{{ $currency->code }}" class="check" checked>
                        {{ $currency->code }} {{ $currency->symbol }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        <label class="check-row">
            <input type="checkbox" data-param="convert" name="convert" value="1" class="check">
            <span>{{ __('dashboard.pages.reports.show_converted', ['code' => config('currency.base_currency')]) }}
                <span class="hint block">{{ __('dashboard.pages.reports.historical_rate_hint') }}</span>
            </span>
        </label>
    </form>
    <div id="report-body" data-list><x-operations.loading /></div>
</div>
