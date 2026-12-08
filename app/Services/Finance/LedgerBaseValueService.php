<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Repositories\Eloquent\Booking\BookingEloquentRepository;
use App\Repositories\Eloquent\ClubExpense\ClubExpenseEloquentRepository;
use App\Repositories\Eloquent\MerchandiseOrder\MerchandiseOrderEloquentRepository;
use App\Repositories\Eloquent\Refund\RefundEloquentRepository;
use App\Services\Finance\Payments\ExactMath;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;

/**
 * Base-currency value of the ledger, per currency, using each line's OWN applied rate (amount / rate,
 * exact rationals; rounded once, half up, at the end). A currency with any line whose rate is unknown
 * (legacy, rate_incomplete) is reported as not convertible instead of silently dropping that money.
 */
final readonly class LedgerBaseValueService
{
    public function __construct(
        private BookingEloquentRepository $bookings,
        private MerchandiseOrderEloquentRepository $orders,
        private ClubExpenseEloquentRepository $expenses,
        private RefundEloquentRepository $refunds,
    ) {}

    /**
     * @return array<int, array{revenue: int, expenses: int, refunds: int, convertible: bool}> keyed by currency id
     */
    public function forRange(CarbonInterface $start, CarbonInterface $end, ?int $creatorId): array
    {
        $result = [];

        $this->accumulate($result, 'revenue', $this->bookings->getRevenueByCurrencyAndRate($start, $end, $creatorId));
        $this->accumulate($result, 'revenue', $this->orders->getRevenueByCurrencyAndRate($start, $end, $creatorId));
        $this->accumulate($result, 'expenses', $this->expenses->getTotalsByCurrencyAndRate($start, $end, $creatorId));
        $this->accumulate($result, 'refunds', $this->refunds->getTotalsByCurrencyAndRate($start, $end, $creatorId));

        return array_map(fn (array $row): array => [
            'revenue' => $this->round($row['revenue']),
            'expenses' => $this->round($row['expenses']),
            'refunds' => $this->round($row['refunds']),
            'convertible' => $row['convertible'],
        ], $result);
    }

    /**
     * @param  array<int, array<string, mixed>>  $result
     * @param  iterable<object{currency_id: int, rate: ?string, total: int}>  $rows
     */
    private function accumulate(array &$result, string $bucket, iterable $rows): void
    {
        foreach ($rows as $row) {
            $result[$row->currency_id] ??= [
                'revenue' => BigRational::zero(),
                'expenses' => BigRational::zero(),
                'refunds' => BigRational::zero(),
                'convertible' => true,
            ];

            if ($row->rate === null || (float) $row->rate <= 0.0) {
                $result[$row->currency_id]['convertible'] = false;

                continue;
            }

            $result[$row->currency_id][$bucket] = $result[$row->currency_id][$bucket]
                ->plus(ExactMath::value($row->total, (string) $row->rate));
        }
    }

    private function round(BigRational $value): int
    {
        return $value->toScale(0, RoundingMode::HalfUp)->toInt();
    }
}
