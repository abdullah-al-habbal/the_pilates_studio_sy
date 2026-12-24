@php($t = fn (string $key, array $replace = []) => __("dashboard.pages.reports.{$key}", $replace))
@if ($report === null)
    <p class="glass-card rounded-2xl p-8 text-center text-slate-500">{{ $t('filters.custom_hint') }}</p>
@else
    @php($base = $report['base'])
    <div class="space-y-4">
        @if ($report['converted'])
            <details class="glass-card rounded-2xl p-4">
                <summary class="cursor-pointer font-semibold">{{ $t('base_conversion_notice') }}</summary>
                <p class="mt-2 text-sm">{{ $t('conversion_notice_message', ['code' => $base->code]) }}</p>
            </details>
        @endif

        @foreach ($report['summary'] as $row)
            @php($money = fn (int $amount) => number_format($amount, $row->currencyDecimals) . ' ' . $row->currencySymbol)
            @php($inBase = fn (?int $amount) => $amount === null ? '—' : number_format($amount, $base->decimal_places) . ' ' . $base->symbol)
            <section class="space-y-3">
                <h3 class="text-lg font-semibold">{{ $t('financial_summary', ['currency' => $row->currencyCode]) }}</h3>
                @include('admin.operations.insights._tiles', ['tiles' => [
                    [$t('total_revenue_with_code', ['code' => $row->currencyCode]), $money($row->totalRevenue), null],
                    [$t('package_revenue'), $money($row->packageRevenue), null],
                    [$t('merchandise_revenue'), $money($row->merchandiseRevenue), null],
                    [$t('expenses'), $money($row->totalExpenses), null],
                    [$t('refunds'), $money($row->totalRefunds), null],
                    [$t('true_balance'), $money($row->trueBalance), null],
                ]])
                @if ($row->baseConversionExcluded)
                    <p class="rounded-xl bg-amber-100 p-3 text-sm text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">
                        <strong>{{ $t('excluded_from_base_title', ['currency' => $row->currencyCode, 'code' => $base->code]) }}</strong>
                        {{ $t('excluded_from_base', ['currency' => $row->currencyCode, 'code' => $base->code]) }}
                    </p>
                @endif
                @if ($report['converted'] && $row->baseConversionApplied && $row->currencyCode !== $base->code)
                    <details class="glass-card rounded-2xl p-4">
                        <summary class="cursor-pointer font-medium">{{ $t('converted_to', ['code' => $base->code]) }}</summary>
                        <p class="my-2 text-sm text-slate-500">{{ $t('historical_rate_description') }}</p>
                        @include('admin.operations.insights._tiles', ['tiles' => [
                            [$t('total_revenue_in', ['code' => $base->code]), $inBase($row->totalRevenueInBase), null],
                            [$t('true_balance_in', ['code' => $base->code]), $inBase($row->trueBalanceInBase), null],
                        ]])
                    </details>
                @endif
            </section>
        @endforeach

        @include('admin.operations.insights._tiles', ['tiles' => [
            [$t('stats.total_bookings'), number_format($report['bookings']), null],
            [$t('stats.total_merchandise_orders'), number_format($report['orders']), null],
        ]])

        <div class="grid gap-4 @3xl:grid-cols-2">
            <section class="glass-card min-w-0 rounded-2xl p-4">
                <h3 class="font-semibold">{{ $t('popular_classes.heading') }}</h3>
                <ul class="mt-3 space-y-3">
                    @forelse ($report['classes'] as $class)
                        <li>
                            <p class="font-medium break-words">{{ $class['title'] }}</p>
                            <p class="text-sm text-slate-500">
                                {{ $t('popular_classes.attendees', ['count' => $class['attendees']]) }} ·
                                {{ $t('popular_classes.sessions', ['count' => $class['sessions']]) }} ·
                                {{ $t('popular_classes.avg', ['count' => $class['average']]) }} ·
                                {{ __('dashboard.operations_ui.insights.share', ['percent' => $class['share']]) }}
                            </p>
                        </li>
                    @empty
                        <li class="text-sm text-slate-500">{{ $t('no_data') }}</li>
                    @endforelse
                </ul>
            </section>
            <section class="glass-card min-w-0 rounded-2xl p-4">
                <h3 class="font-semibold">{{ $t('top_merchandise.heading') }}</h3>
                <ul class="mt-3 space-y-3">
                    @forelse ($report['merchandise'] as $item)
                        <li>
                            <p class="font-medium break-words">{{ $item['name'] }}</p>
                            <p class="text-sm text-slate-500"><span dir="auto">{{ $item['revenue'] }}</span> · {{ $t('top_merchandise.sold', ['count' => $item['quantity']]) }}</p>
                        </li>
                    @empty
                        <li class="text-sm text-slate-500">{{ $t('no_sales') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
@endif
