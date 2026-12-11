<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Data\Reports\CurrencySummaryData;
use App\Models\Currency;
use App\Repositories\Eloquent\Booking\BookingEloquentRepository;
use App\Repositories\Eloquent\Classes\ClassesEloquentRepository;
use App\Repositories\Eloquent\MerchandiseOrder\MerchandiseOrderEloquentRepository;
use App\Services\Currency\CurrencyService;
use App\Services\Finance\DailyBalanceService;
use App\Support\Time\StudioTime;
use BackedEnum;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Concerns\InteractsWithInfolists;
use Filament\Infolists\Contracts\HasInfolists;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class Reports extends Page implements HasInfolists
{
    use InteractsWithInfolists;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-bar';

    protected string $view = 'filament.admin.pages.reports';

    protected static ?int $navigationSort = 2;

    public string $period = 'daily';

    public string $dailyDate = '';

    public string $month = '';

    public string $year = '';

    public string $customStart = '';

    public string $customEnd = '';

    public bool $convertToBase = false;

    public array $selectedCurrencies = [];

    /** @var array<string, bool> currency code => ticked; binds the filter checkboxes to page state */
    public array $currencyChecks = [];

    private ?array $_stats = null;

    private ?Collection $_classes = null;

    private ?Collection $_merch = null;

    public static function canAccess(): bool
    {
        return Gate::allows('finance.view-reports');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return Gate::allows('finance.view-reports');
    }

    /**
     * Livewire runs this on the same request that ticks a box, before render. The previous
     * afterStateUpdated callback ran after the report was built, so the report lagged one click
     * behind and `+` on the filtered array dropped a re-ticked currency on an index clash.
     */
    public function updatedCurrencyChecks(): void
    {
        $this->selectedCurrencies = array_keys(array_filter($this->currencyChecks));
        $this->resetReportCaches();
        // Filament builds the schema while resolving the ticked field, i.e. before this hook ran.
        unset($this->cachedSchemas['reportsInfolist']);
    }

    public function mount(): void
    {
        $this->dailyDate = StudioTime::now()->toDateString();
        $this->month = StudioTime::now()->format('Y-m');
        $this->year = StudioTime::now()->format('Y');

        $this->selectedCurrencies = Currency::where('is_active', true)->pluck('code')->toArray();
        $this->currencyChecks = array_fill_keys($this->selectedCurrencies, true);
    }

    public static function getNavigationLabel(): string
    {
        return __('dashboard.navigation.reports');
    }

    public function getHeading(): string
    {
        return __('dashboard.pages.reports.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('dashboard.navigation.groups.operations');
    }

    public static function getNavigationBadge(): ?string
    {
        $service = app(DailyBalanceService::class);
        $currency = app(CurrencyService::class)->getDefaultCurrency();
        $summary = $service->getSummary(StudioTime::now()->toDateString(), [$currency->code]);
        $item = $summary->firstWhere('currencyCode', $currency->code);

        if (! $item) {
            return '—';
        }
        $amount = $item->baseConversionApplied && $item->totalRevenueInBase !== null
            ? $item->totalRevenueInBase
            : $item->totalRevenue;

        return number_format($amount, $currency->decimal_places) . ' ' . $currency->symbol;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'success';
    }

    public function getPeriodDates(): array
    {
        $tz = StudioTime::timezone();

        return match ($this->period) {
            'daily' => [Carbon::parse($this->dailyDate, $tz)->startOfDay(), Carbon::parse($this->dailyDate, $tz)->endOfDay()],
            'monthly' => [Carbon::parse($this->month . '-01', $tz)->startOfMonth(), Carbon::parse($this->month . '-01', $tz)->endOfMonth()],
            'yearly' => [Carbon::create((int) $this->year, 1, 1, 0, 0, 0, $tz)->startOfYear(), Carbon::create((int) $this->year, 1, 1, 0, 0, 0, $tz)->endOfYear()],
            'custom' => [
                $this->customStart ? Carbon::parse($this->customStart, $tz)->startOfDay() : null,
                $this->customEnd ? Carbon::parse($this->customEnd, $tz)->endOfDay() : null,
            ],
            default => [null, null],
        };
    }

    public function updatedPeriod(): void
    {
        $this->resetReportCaches();
    }

    public function updatedDailyDate(): void
    {
        $this->resetReportCaches();
    }

    public function updatedMonth(): void
    {
        $this->resetReportCaches();
    }

    public function updatedYear(): void
    {
        $this->resetReportCaches();
    }

    public function updatedCustomStart(): void
    {
        $this->resetReportCaches();
    }

    public function updatedCustomEnd(): void
    {
        $this->resetReportCaches();
    }

    public function updatedConvertToBase(): void
    {
        $this->resetReportCaches();
    }

    private function resetReportCaches(): void
    {
        $this->_stats = null;
        $this->_classes = null;
        $this->_merch = null;
    }

    private function buildSummaryData(): Collection
    {
        [$start, $end] = $this->getPeriodDates();

        if ($start === null || $end === null) {
            $start = Carbon::parse(StudioTime::now()->toDateString());
            $end = $start->copy();
        }

        return app(DailyBalanceService::class)->getSummaryForRange(
            start: $start,
            end: $end,
            currencies: $this->selectedCurrencies ?: null,
            convertToBase: $this->convertToBase,
        );
    }

    private function formatCurrency(
        int $amount,
        string $symbol,
        int $decimals,
    ): string {
        return number_format($amount, $decimals) . ' ' . $symbol;
    }

    private function buildCurrencySections(
        Collection $summary,
        Currency $baseCurrency,
        bool $hasBaseConversion,
    ): array {
        return $summary->flatMap(function (CurrencySummaryData $currency) use ($baseCurrency, $hasBaseConversion): array {
            $fmt = fn (int $v): string => $this->formatCurrency(
                amount: $v,
                symbol: $currency->currencySymbol,
                decimals: $currency->currencyDecimals,
            );

            $fmtBase = fn (?int $v): string => $v !== null
                ? $this->formatCurrency(
                    amount: $v,
                    symbol: $baseCurrency->symbol,
                    decimals: $baseCurrency->decimal_places,
                )
                : '—';

            $sections = [];

            $sections[] = Section::make(__('dashboard.pages.reports.financial_summary', ['currency' => $currency->currencyCode]))
                ->icon('heroicon-o-banknotes')
                ->iconColor('primary')
                ->schema([
                    Grid::make(['default' => 1, 'sm' => 2, 'lg' => 3])
                        ->schema([
                            TextEntry::make("revenue_{$currency->currencyId}")
                                ->label(__('dashboard.pages.reports.total_revenue_with_code', ['code' => $currency->currencyCode]))
                                ->state($fmt($currency->totalRevenue))
                                ->icon('heroicon-o-currency-dollar')
                                ->iconColor('primary')
                                ->weight(FontWeight::Bold),
                            TextEntry::make("packages_{$currency->currencyId}")
                                ->label(__('dashboard.pages.reports.package_revenue'))
                                ->state($fmt($currency->packageRevenue))
                                ->icon('heroicon-o-ticket')
                                ->iconColor('success'),
                            TextEntry::make("merch_{$currency->currencyId}")
                                ->label(__('dashboard.pages.reports.merchandise_revenue'))
                                ->state($fmt($currency->merchandiseRevenue))
                                ->icon('heroicon-o-shopping-bag')
                                ->iconColor('warning'),
                            TextEntry::make("expenses_{$currency->currencyId}")
                                ->label(__('dashboard.pages.reports.expenses'))
                                ->state($fmt($currency->totalExpenses))
                                ->icon('heroicon-o-arrow-trending-down')
                                ->iconColor('rose'),
                            TextEntry::make("refunds_{$currency->currencyId}")
                                ->label(__('dashboard.pages.reports.refunds'))
                                ->state($fmt($currency->totalRefunds))
                                ->icon('heroicon-o-receipt-refund')
                                ->iconColor('amber'),
                            TextEntry::make("balance_{$currency->currencyId}")
                                ->label(__('dashboard.pages.reports.true_balance'))
                                ->state($fmt($currency->trueBalance))
                                ->icon('heroicon-o-calculator')
                                ->iconColor($currency->trueBalance >= 0 ? 'emerald' : 'rose')
                                ->weight(FontWeight::Black),
                        ]),
                ]);

            if ($currency->baseConversionExcluded) {
                $sections[] = Section::make(__('dashboard.pages.reports.excluded_from_base_title', ['currency' => $currency->currencyCode, 'code' => $baseCurrency->code]))
                    ->icon('heroicon-o-exclamation-triangle')
                    ->iconColor('amber')
                    ->description(__('dashboard.pages.reports.excluded_from_base', ['currency' => $currency->currencyCode, 'code' => $baseCurrency->code]));
            }

            if ($hasBaseConversion && $currency->baseConversionApplied && $currency->currencyCode !== $baseCurrency->code) {
                $sections[] = Section::make(__('dashboard.pages.reports.converted_to', ['code' => $baseCurrency->code]))
                    ->icon('heroicon-o-arrow-path')
                    ->iconColor('gray')
                    ->collapsed()
                    ->description(__('dashboard.pages.reports.historical_rate_description'))
                    ->schema([
                        Grid::make(['default' => 1, 'sm' => 2])
                            ->schema([
                                TextEntry::make("revenue_base_{$currency->currencyId}")
                                    ->label(__('dashboard.pages.reports.total_revenue_in', ['code' => $baseCurrency->code]))
                                    ->state($fmtBase($currency->totalRevenueInBase))
                                    ->icon('heroicon-o-currency-dollar')
                                    ->iconColor('primary'),
                                TextEntry::make("balance_base_{$currency->currencyId}")
                                    ->label(__('dashboard.pages.reports.true_balance_in', ['code' => $baseCurrency->code]))
                                    ->state($fmtBase($currency->trueBalanceInBase))
                                    ->icon('heroicon-o-calculator')
                                    ->iconColor($currency->trueBalanceInBase >= 0 ? 'emerald' : 'rose'),
                            ]),
                    ]);
            }

            return $sections;
        })->values()->all();
    }

    private function buildCurrencyFilterSection(): Section
    {
        return Section::make(__('dashboard.pages.reports.filter_by_currency'))
            ->icon('heroicon-o-funnel')
            ->schema([
                Grid::make(['default' => 2, 'sm' => 3, 'md' => 4])
                    ->schema(
                        Currency::where('is_active', true)->get()->map(
                            fn (Currency $curr) => Checkbox::make("currencyChecks.{$curr->code}")
                                ->label("{$curr->code} {$curr->symbol}")
                                ->live(),
                        )->toArray(),
                    ),
            ]);
    }

    private function buildDisplayOptionsSection(Currency $baseCurrency): Section
    {
        return Section::make(__('dashboard.pages.reports.display_options'))
            ->icon('heroicon-o-cog-6-tooth')
            ->schema([
                Toggle::make('convertToBase')
                    ->label(__('dashboard.pages.reports.show_converted', ['code' => $baseCurrency->code]))
                    ->helperText(__('dashboard.pages.reports.historical_rate_hint'))
                    ->live()
                    ->afterStateUpdated(fn ($state) => $this->convertToBase = $state),
            ]);
    }

    private function buildStatsGrid(): Grid
    {
        $stats = $this->stats();

        return Grid::make(['default' => 1, 'sm' => 2, 'lg' => 2, 'xl' => 2])
            ->schema([
                Section::make()->schema([
                    TextEntry::make('total_bookings')
                        ->label(__('dashboard.pages.reports.stats.total_bookings'))
                        ->state(number_format($stats['total_bookings']))
                        ->icon('heroicon-o-calendar-days')->iconColor('info')
                        ->weight(FontWeight::Bold),
                ]),
                Section::make()->schema([
                    TextEntry::make('total_orders')
                        ->label(__('dashboard.pages.reports.stats.total_merchandise_orders'))
                        ->state(number_format($stats['total_merchandise_orders']))
                        ->icon('heroicon-o-archive-box')->iconColor('gray')
                        ->weight(FontWeight::Bold),
                ]),
            ]);
    }

    private function buildAnalyticsGrid(): Grid
    {
        $classes = $this->popularClasses();
        $merch = $this->merchandiseSales();
        $stats = $this->stats();

        return Grid::make(['default' => 1, 'lg' => 2])
            ->schema([
                Section::make(__('dashboard.pages.reports.popular_classes.heading'))
                    ->icon('heroicon-o-fire')->iconColor('warning')
                    ->schema(
                        $classes->isEmpty()
                        ? [TextEntry::make('no_classes')->hiddenLabel()->state(__('dashboard.pages.reports.no_data'))->color('gray')]
                        : $classes->values()->map(function ($class, int $i) use ($stats): TextEntry {
                            $locale = app()->getLocale();
                            $title = is_array($class->title)
                                ? ($class->title[$locale] ?? $class->title['en'])
                                : ($class->title);
                            $pct = $stats['total_bookings'] > 0
                                ? min(100, round(($class->total_attendance / $stats['total_bookings']) * 100))
                                : 0;

                            return TextEntry::make('class_' . $i)
                                ->label($title)
                                ->state(
                                    __('dashboard.pages.reports.popular_classes.attendees', ['count' => $class->total_attendance])
                                    . '   ·   '
                                    . __('dashboard.pages.reports.popular_classes.sessions', ['count' => $class->sessions_count])
                                    . '   ·   '
                                    . __('dashboard.pages.reports.popular_classes.avg', ['count' => $class->avg_attendance]),
                                )
                                ->badge()->color('primary')
                                ->tooltip($pct . '% of total bookings');
                        })->toArray(),
                    ),

                Section::make(__('dashboard.pages.reports.top_merchandise.heading'))
                    ->icon('heroicon-o-chart-bar-square')->iconColor('success')
                    ->schema(
                        $merch->isEmpty()
                        ? [TextEntry::make('no_merch')->hiddenLabel()->state(__('dashboard.pages.reports.no_data'))->color('gray')]
                        : $merch->values()->map(function ($item, int $i): TextEntry {
                            $locale = app()->getLocale();
                            $name = is_array($item->name)
                                ? ($item->name[$locale] ?? $item->name['en'] ?? '')
                                : ($item->name ?? '');

                            $itemCurrency = Currency::findOrFail($item->currency_id);

                            return TextEntry::make('merch_' . $i)
                                ->label($name)
                                ->state(
                                    number_format((int) $item->revenue, $itemCurrency->decimal_places)
                                    . ' ' . $itemCurrency->symbol
                                    . " ({$itemCurrency->code})"
                                    . ' · '
                                    . __('dashboard.pages.reports.top_merchandise.sold', ['count' => $item->quantity]),
                                )
                                ->badge()->color('success')->icon('heroicon-o-cube');
                        })->toArray(),
                    ),
            ]);
    }

    public function reportsInfolist(Schema $schema): Schema
    {
        $summary = $this->buildSummaryData();
        $baseCurrency = app(CurrencyService::class)->getBaseCurrency();

        $hasBaseConversion = $summary->contains(
            fn (CurrencySummaryData $item): bool => $item->baseConversionApplied,
        );

        return $schema->components(array_merge(
            [
                $hasBaseConversion
                ? Section::make(__('dashboard.pages.reports.base_conversion_notice'))
                    ->icon('heroicon-o-exclamation-triangle')
                    ->iconColor('amber')
                    ->schema([
                        TextEntry::make('conversion_notice')
                            ->state(__('dashboard.pages.reports.conversion_notice_message', ['code' => $baseCurrency->code]))
                            ->hiddenLabel()
                            ->columnSpanFull(),
                    ])
                    ->collapsible()
                    ->collapsed()
                : null,

                $this->buildCurrencyFilterSection(),

                $this->buildDisplayOptionsSection($baseCurrency),
            ],
            $this->buildCurrencySections($summary, $baseCurrency, $hasBaseConversion),
            [
                $this->buildStatsGrid(),

                $this->buildAnalyticsGrid(),
            ],
        ));
    }

    private function stats(): array
    {
        if ($this->_stats !== null) {
            return $this->_stats;
        }

        [$start, $end] = $this->getPeriodDates();

        return $this->_stats = [
            'total_bookings' => app(BookingEloquentRepository::class)->getTotalCount($start, $end),
            'total_merchandise_orders' => app(MerchandiseOrderEloquentRepository::class)->getTotalCount($start, $end),
        ];
    }

    private function popularClasses(): Collection
    {
        if ($this->_classes !== null) {
            return $this->_classes;
        }
        [$start, $end] = $this->getPeriodDates();

        return $this->_classes = app(ClassesEloquentRepository::class)->getPopularClassesSummary(5, $start, $end);
    }

    private function merchandiseSales(): Collection
    {
        if ($this->_merch !== null) {
            return $this->_merch;
        }
        [$start, $end] = $this->getPeriodDates();

        return $this->_merch = app(MerchandiseOrderEloquentRepository::class)->getTopSellingSummary(5, $start, $end);
    }
}
