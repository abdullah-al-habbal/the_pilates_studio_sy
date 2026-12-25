@php($t = fn (string $key, array $replace = []) => __("dashboard.pages.reports.{$key}", $replace))
@if ($report === null)
    <p class="card empty">{{ $t('filters.custom_hint') }}</p>
@else
    @php($base = $report['base'])
    <div class="space-y-4">
        @if ($report['converted'])
            <details class="card py-1!">
                <summary class="disclosure"><span class="chevron" aria-hidden="true"></span>{{ $t('base_conversion_notice') }}</summary>
                <p class="pb-3 text-sm">{{ $t('conversion_notice_message', ['code' => $base->code]) }}</p>
            </details>
        @endif

        @foreach ($report['summary'] as $row)
            @php($money = fn (int $amount) => \App\Support\Finance\MoneyText::write($amount, $row->currencyCode, $row->currencyDecimals))
            @php($inBase = fn (?int $amount) => \App\Support\Finance\MoneyText::of($amount, $base))
            <section class="space-y-3">
                <h3 class="section-title">{{ $t('financial_summary', ['currency' => $row->currencyCode]) }}</h3>
                <x-operations.tiles :tiles="[
                    [$t('total_revenue_with_code', ['code' => $row->currencyCode]), $money($row->totalRevenue), null],
                    [$t('package_revenue'), $money($row->packageRevenue), null],
                    [$t('merchandise_revenue'), $money($row->merchandiseRevenue), null],
                    [$t('expenses'), $money($row->totalExpenses), null],
                    [$t('refunds'), $money($row->totalRefunds), null],
                    [$t('true_balance'), $money($row->trueBalance), null],
                ]" />
                @if ($row->baseConversionExcluded)
                    <p data-tone="warning" class="notice">
                        <strong>{{ $t('excluded_from_base_title', ['currency' => $row->currencyCode, 'code' => $base->code]) }}</strong>
                        {{ $t('excluded_from_base', ['currency' => $row->currencyCode, 'code' => $base->code]) }}
                    </p>
                @endif
                @if ($report['converted'] && $row->baseConversionApplied && $row->currencyCode !== $base->code)
                    <details class="card py-1!">
                        <summary class="disclosure"><span class="chevron" aria-hidden="true"></span>{{ $t('converted_to', ['code' => $base->code]) }}</summary>
                        <p class="pb-3 text-sm text-muted">{{ $t('historical_rate_description') }}</p>
                        <x-operations.tiles :tiles="[
                            [$t('total_revenue_in', ['code' => $base->code]), $inBase($row->totalRevenueInBase), null],
                            [$t('true_balance_in', ['code' => $base->code]), $inBase($row->trueBalanceInBase), null],
                        ]" />
                    </details>
                @endif
            </section>
        @endforeach

        <x-operations.tiles :tiles="[
            [$t('stats.total_bookings'), number_format($report['bookings']), null],
            [$t('stats.total_merchandise_orders'), number_format($report['orders']), null],
        ]" />

        <div class="grid gap-4 @3xl:grid-cols-2">
            <section class="card">
                <h3 class="section-title">{{ $t('popular_classes.heading') }}</h3>
                <ul class="mt-3 space-y-3">
                    @forelse ($report['classes'] as $class)
                        <li>
                            <p class="font-medium break-words">{{ $class['title'] }}</p>
                            <p class="text-sm text-muted">
                                {{ $t('popular_classes.attendees', ['count' => $class['attendees']]) }} ·
                                {{ $t('popular_classes.sessions', ['count' => $class['sessions']]) }} ·
                                {{ $t('popular_classes.avg', ['count' => $class['average']]) }}
                            </p>
                        </li>
                    @empty
                        <li class="text-sm text-muted">{{ $t('no_data') }}</li>
                    @endforelse
                </ul>
            </section>
            <section class="card">
                <h3 class="section-title">{{ $t('top_merchandise.heading') }}</h3>
                <ul class="mt-3 space-y-3">
                    @forelse ($report['merchandise'] as $item)
                        <li>
                            <p class="font-medium break-words">{{ $item['name'] }}</p>
                            <p class="text-sm text-muted"><span dir="auto">{{ $item['revenue'] }}</span> · {{ $t('top_merchandise.sold', ['count' => $item['quantity']]) }}</p>
                        </li>
                    @empty
                        <li class="text-sm text-muted">{{ $t('no_sales') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
@endif
