<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Data\Reports\CurrencySummaryData;
use App\Models\Currency;
use App\Repositories\Eloquent\Booking\BookingEloquentRepository;
use App\Repositories\Eloquent\ClubExpense\ClubExpenseEloquentRepository;
use App\Repositories\Eloquent\MerchandiseOrder\MerchandiseOrderEloquentRepository;
use App\Repositories\Eloquent\Refund\RefundEloquentRepository;
use App\Services\Currency\CurrencyService;
use App\Support\Time\StudioTime;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

final class DailyBalanceService
{
    public function __construct(
        private readonly BookingEloquentRepository $bookingRepo,
        private readonly MerchandiseOrderEloquentRepository $orderRepo,
        private readonly ClubExpenseEloquentRepository $expenseRepo,
        private readonly RefundEloquentRepository $refundRepo,
        private readonly CurrencyService $currencyService,
        private readonly LedgerBaseValueService $baseValues,
    ) {}

    /**
     * @return Collection<int, CurrencySummaryData>
     */
    public function getSummary(?string $date = null, ?array $currencies = null, bool $convertToBase = false): Collection
    {
        [$start, $end] = $this->resolveDateRange($date);

        return $this->getSummaryForRange($start, $end, $currencies, $convertToBase);
    }

    /**
     * @return Collection<int, CurrencySummaryData>
     */
    public function getSummaryForRange(
        CarbonInterface $start,
        CarbonInterface $end,
        ?array $currencies = null,
        bool $convertToBase = false,
    ): Collection {
        $start = Carbon::parse($start->toDateString(), StudioTime::timezone())->startOfDay();
        $end = Carbon::parse($end->toDateString(), StudioTime::timezone())->endOfDay();
        $baseCurrency = $this->currencyService->getBaseCurrency();

        $creatorId = $this->resolveCreatorScope();

        $expenseTotals = $this->expenseRepo->getTotalsByCurrency($start, $end, $creatorId);
        $refundTotals = $this->refundRepo->getTotalsByCurrency($start, $end, $creatorId);
        $baseValues = $convertToBase ? $this->baseValues->forRange($start, $end, $creatorId) : [];

        $packageTotals = $this->bookingRepo->getRevenueByCurrency($start, $end, $creatorId)->keyBy('currency_id');
        $orderTotals = $this->orderRepo->getRevenueByCurrency($start, $end, $creatorId)->keyBy('currency_id');

        // Switching a currency off stops new payments in it. The money already recorded stays.
        $recorded = collect([$packageTotals, $orderTotals, $expenseTotals, $refundTotals])->flatMap(fn ($totals) => $totals->keys())->unique();
        $query = Currency::where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $recorded))->orderBy('id');
        if (! empty($currencies)) {
            $query->whereIn('code', $currencies);
        }

        return $query->get()->map(function (Currency $currency) use (
            $packageTotals,
            $orderTotals,
            $expenseTotals,
            $refundTotals,
            $baseValues,
            $convertToBase,
            $baseCurrency,
        ): CurrencySummaryData {
            $pkgRevenueRaw = $packageTotals->get($currency->id)?->total_revenue ?? 0;
            $merchRevenueRaw = $orderTotals->get($currency->id)?->total_revenue ?? 0;

            $expensesRaw = (int) ($expenseTotals->get($currency->id)?->total ?? 0);
            $refundsRaw = (int) ($refundTotals->get($currency->id)?->total ?? 0);

            $totalRevenueRaw = $pkgRevenueRaw + $merchRevenueRaw;
            $trueBalanceRaw = $totalRevenueRaw - $expensesRaw - $refundsRaw;

            $baseConversionApplied = false;
            $baseCurrencyCode = null;
            $totalRevenueInBase = null;
            $trueBalanceInBase = null;
            $baseConversionExcluded = false;

            if ($convertToBase && $currency->id === $baseCurrency->id) {
                $baseConversionApplied = true;
                $baseCurrencyCode = $baseCurrency->code;
                $totalRevenueInBase = $totalRevenueRaw;
                $trueBalanceInBase = $trueBalanceRaw;
            } elseif ($convertToBase) {
                // Exact per-line conversion with each payment's own rate. A currency holding any line
                // without a known rate is not converted at all rather than reported with money missing.
                $values = $baseValues[$currency->id] ?? ['revenue' => 0, 'expenses' => 0, 'refunds' => 0, 'convertible' => true];

                if ($values['convertible']) {
                    $baseConversionApplied = true;
                    $baseCurrencyCode = $baseCurrency->code;
                    $totalRevenueInBase = $values['revenue'];
                    $trueBalanceInBase = $values['revenue'] - $values['expenses'] - $values['refunds'];
                } else {
                    $baseConversionExcluded = true;
                }
            }

            return new CurrencySummaryData(
                currencyId: $currency->id,
                currencyCode: $currency->code,
                currencySymbol: $currency->symbol,
                currencyDecimals: $currency->decimal_places,
                packageRevenue: $pkgRevenueRaw,
                merchandiseRevenue: $merchRevenueRaw,
                totalRevenue: $totalRevenueRaw,
                totalExpenses: $expensesRaw,
                totalRefunds: $refundsRaw,
                trueBalance: $trueBalanceRaw,
                baseConversionApplied: $baseConversionApplied,
                baseCurrencyCode: $baseCurrencyCode,
                totalRevenueInBase: $totalRevenueInBase,
                trueBalanceInBase: $trueBalanceInBase,
                baseConversionExcluded: $baseConversionExcluded,
            );
        });
    }

    private function resolveCreatorScope(): ?int
    {
        $user = Auth::user();
        if (! $user || $user->isMainAdmin()) {
            return null;
        }

        return $user->id;
    }

    private function resolveDateRange(?string $date): array
    {
        $d = $date ? Carbon::parse($date) : Carbon::parse(StudioTime::now()->toDateString());

        return [$d->copy()->startOfDay(), $d->copy()->endOfDay()];
    }
}
