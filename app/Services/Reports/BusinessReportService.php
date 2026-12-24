<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\CurrencySummaryData;
use App\Models\Currency;
use App\Repositories\Eloquent\Booking\BookingEloquentRepository;
use App\Repositories\Eloquent\Classes\ClassesEloquentRepository;
use App\Repositories\Eloquent\MerchandiseOrder\MerchandiseOrderEloquentRepository;
use App\Services\Currency\CurrencyService;
use App\Services\Finance\DailyBalanceService;
use App\Support\Time\StudioTime;
use Illuminate\Support\Carbon;

/** Business report for a day, month, year or any range. */
final class BusinessReportService
{
    public const PERIODS = ['daily', 'monthly', 'yearly', 'custom'];

    public function __construct(
        private readonly DailyBalanceService $balances,
        private readonly CurrencyService $currencies,
        private readonly BookingEloquentRepository $bookings,
        private readonly MerchandiseOrderEloquentRepository $orders,
        private readonly ClassesEloquentRepository $classes,
    ) {}

    /**
     * Null when a custom range is still missing one of its ends.
     *
     * @param  array{period: string, date?: ?string, month?: ?string, year?: int|string|null, from?: ?string, to?: ?string}  $input
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public function range(array $input): ?array
    {
        $zone = StudioTime::timezone();
        $now = StudioTime::now();
        $at = fn (string $value): Carbon => Carbon::parse($value, $zone);

        if ($input['period'] === 'custom') {
            return blank($input['from'] ?? null) || blank($input['to'] ?? null)
                ? null
                : [$at($input['from'])->startOfDay(), $at($input['to'])->endOfDay()];
        }

        return match ($input['period']) {
            'monthly' => [$at(($input['month'] ?? $now->format('Y-m')) . '-01')->startOfMonth(), $at(($input['month'] ?? $now->format('Y-m')) . '-01')->endOfMonth()],
            'yearly' => [$at(($input['year'] ?? $now->year) . '-01-01')->startOfYear(), $at(($input['year'] ?? $now->year) . '-01-01')->endOfYear()],
            default => [$at($input['date'] ?? $now->toDateString())->startOfDay(), $at($input['date'] ?? $now->toDateString())->endOfDay()],
        };
    }

    /**
     * @param  array{0: Carbon, 1: Carbon}  $range
     * @param  list<string>  $codes  empty means every currency
     *
     * @return array<string, mixed>
     */
    public function build(array $range, array $codes, bool $convert): array
    {
        [$start, $end] = $range;
        $base = $this->currencies->getBaseCurrency();
        $summary = $this->balances->getSummaryForRange(start: $start, end: $end, currencies: $codes ?: null, convertToBase: $convert);
        $totalBookings = $this->bookings->getTotalCount($start, $end);
        $locale = app()->getLocale();
        $name = fn (mixed $value): string => (string) (is_array($value) ? ($value[$locale] ?? $value['en'] ?? '') : $value);

        return [
            'base' => $base,
            'summary' => $summary,
            'converted' => $summary->contains(fn (CurrencySummaryData $item): bool => $item->baseConversionApplied),
            'bookings' => $totalBookings,
            'orders' => $this->orders->getTotalCount($start, $end),
            'classes' => $this->classes->getPopularClassesSummary(5, $start, $end)->values()->map(fn (object $class): array => [
                'title' => $name($class->title),
                'attendees' => $class->total_attendance,
                'sessions' => $class->sessions_count,
                'average' => $class->avg_attendance,
                'share' => $totalBookings > 0 ? (int) min(100, round(($class->total_attendance / $totalBookings) * 100)) : 0,
            ])->all(),
            'merchandise' => $this->orders->getTopSellingSummary(5, $start, $end)->values()->map(function (object $item) use ($name): array {
                $currency = Currency::findOrFail($item->currency_id);

                return [
                    'name' => $name($item->name),
                    'revenue' => number_format((int) $item->revenue, $currency->decimal_places) . " {$currency->symbol} ({$currency->code})",
                    'quantity' => $item->quantity,
                ];
            })->all(),
        ];
    }

    /** Today's revenue in the default currency, for the sidebar badge. */
    public function todayBadge(): string
    {
        $currency = $this->currencies->getDefaultCurrency();
        $item = $this->balances->getSummary(StudioTime::now()->toDateString(), [$currency->code])->firstWhere('currencyCode', $currency->code);

        if ($item === null) {
            return '—';
        }

        $amount = $item->baseConversionApplied && $item->totalRevenueInBase !== null ? $item->totalRevenueInBase : $item->totalRevenue;

        return number_format($amount, $currency->decimal_places) . ' ' . $currency->symbol;
    }
}
