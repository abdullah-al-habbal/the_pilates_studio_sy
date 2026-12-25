{{-- Filled by public/js/operations/modules/finance.js --}}
@php($t = fn (string $key) => __("dashboard.operations_ui.finance.{$key}"))
@php($today = \App\Support\Time\StudioTime::now()->toDateString())
<div class="space-y-4">
    <x-operations.page-header :title="$t('title')" :description="$t('description')" />

    <div class="toolbar">
        <div data-filter-field>
            <label for="balance-date" class="label">{{ __('dashboard.operations_ui.classes.date') }}</label>
            <input type="text" data-operations-picker="date" data-param="date" id="balance-date" value="{{ $today }}" class="input">
        </div>
        <fieldset id="currency-filters">
            <legend class="label">{{ $t('show_label') }}</legend>
            <div class="flex flex-wrap gap-2">
                @foreach (app(\App\Services\Currency\CurrencyService::class)->getReportCurrencies() as $currency)
                    <label class="btn has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-(--focus)">
                        <input type="checkbox" data-param="currencies" name="currency" value="{{ $currency->code }}" @checked($loop->first) class="sr-only">
                        {{ $currency->code }} {{ $currency->symbol }}
                    </label>
                @endforeach
                <button type="button" data-all-currencies class="btn btn-quiet">{{ __('dashboard.operations_ui.records.all') }}</button>
            </div>
        </fieldset>
        <label class="check-row">
            <input type="checkbox" data-param="convert" value="1" id="convert-to-base" class="check">
            {{ $t('convert_to_base') }} ({{ $defaultCurrency->code }})
        </label>
    </div>

    <div id="balance-container" data-list class="space-y-4"></div>

    <div class="grid items-start gap-4 @4xl:grid-cols-2">
        <form id="expense-form" novalidate class="card space-y-4">
            <h3 class="section-title">{{ $t('record_expense') }}</h3>
            <div data-alert role="alert"></div>
            <div>
                <label for="category-input" class="label">{{ $t('category_label') }}</label>
                <input name="category_name" data-name="category_name" id="category-input" list="category-options" maxlength="255" dir="auto" required autocomplete="off"
                    placeholder="{{ $t('category_placeholder') }}" aria-describedby="expense-error-category_name" class="input">
                <datalist id="category-options"></datalist>
                <p id="expense-error-category_name" data-error-for="category_name" class="field-error"></p>
            </div>
            <div id="expense-payment"></div>
            <div>
                <label for="expense-date" class="label">{{ $t('expense_date_label') }}</label>
                <input type="text" data-operations-picker="date" id="expense-date" name="date" data-name="date" value="{{ $today }}" class="input">
                <p data-error-for="date" class="field-error"></p>
            </div>
            <div>
                <label for="expense-notes" class="label">{{ $t('notes_label') }}</label>
                <textarea id="expense-notes" name="notes" data-name="notes" rows="2" dir="auto" class="input"></textarea>
                <p data-error-for="notes" class="field-error"></p>
            </div>
            <button type="submit" class="btn btn-primary w-full">{{ $t('save_expense') }}</button>
        </form>

        <div class="card space-y-4">
            <h3 class="section-title">{{ $t('expense_breakdown') }}</h3>
            <div id="expense-breakdown" data-list class="max-h-96 overflow-y-auto"></div>
        </div>
    </div>
</div>
