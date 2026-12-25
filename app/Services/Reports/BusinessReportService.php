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
use App\Services\Finance\LedgerBaseValueService;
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
        private readonly LedgerBaseValueService $baseValues,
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
        $locale = app()->getLocale();
        $name = fn (mixed $value): string => (string) (is_array($value) ? ($value[$locale] ?? $value['en'] ?? '') : $value);

        return [
            'base' => $base,
            'summary' => $summary,
            'converted' => $summary->contains(fn (CurrencySummaryData $item): bool => $item->baseConversionApplied),
            'bookings' => $this->bookings->getTotalCount($start, $end),
            'orders' => $this->orders->getTotalCount($start, $end),
            'classes' => $this->classes->getPopularClassesSummary(5, $start, $end)->values()->map(fn (object $class): array => [
                // Several classes share a title: the time tells them apart.
                'title' => $name($class->title) . ($class->start_time ? ' · ' . Carbon::parse($class->start_time)->format('g:i A') : ''),
                'attendees' => $class->total_attendance,
                'sessions' => $class->sessions_count,
                'average' => $class->avg_attendance,
            ])->all(),
            'merchandise' => $this->orders->getTopSellingSummary(5, $start, $end)->map(fn (object $item): array => [
                'name' => $name($item->name),
                'revenue' => collect($item->revenue)->map(function (int $amount, int $currencyId): string {
                    $currency = Currency::findOrFail($currencyId);

                    return number_format($amount, $currency->decimal_places) . " {$currency->symbol} ({$currency->code})";
                })->implode(' + '),
                'quantity' => $item->quantity,
            ])->all(),
        ];
    }

    /** Today's revenue less refunds, of all currencies, in the base currency at each payment's own rate. For the sidebar. */
    public function todayBadge(): string
    {
        $base = $this->currencies->getBaseCurrency();
        $today = StudioTime::now();
        $net = collect($this->baseValues->forRange($today->startOfDay(), $today->endOfDay(), null))
            ->sum(fn (array $currency): int => $currency['revenue'] - $currency['refunds']);

        return number_format($net, $base->decimal_places) . ' ' . $base->symbol;
    }
}
