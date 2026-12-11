<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\Refund;

use App\Models\PaymentEntry;
use App\Models\Refund;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class RefundEloquentRepository
{
    public function create(array $data): Refund
    {
        return Refund::create($data);
    }

    public function getTotalsByCurrency(
        ?CarbonInterface $start = null,
        ?CarbonInterface $end = null,
        ?int $creatorId = null,
    ): Collection {
        return PaymentEntry::query()
            ->where('payable_type', PaymentEntry::TYPE_REFUND)
            ->where('direction', 'out')
            ->when($creatorId, fn ($q) => $q->whereIn('payable_id', Refund::query()->where('refunded_by', $creatorId)->select('id')))
            ->selectRaw('currency_id, SUM(amount) as total')
            ->when($start, fn ($q) => $q->where('occurred_at', '>=', Carbon::instance($start)->utc()))
            ->when($end, fn ($q) => $q->where('occurred_at', '<=', Carbon::instance($end)->utc()))
            ->groupBy('currency_id')
            ->get()
            ->keyBy('currency_id');
    }

    /**
     * Refund payout lines per currency AND applied rate (null rate = legacy line, not convertible).
     *
     * @return Collection<int, object{currency_id: int, rate: ?string, total: int}>
     */
    public function getTotalsByCurrencyAndRate(
        ?CarbonInterface $start = null,
        ?CarbonInterface $end = null,
        ?int $creatorId = null,
    ): Collection {
        return PaymentEntry::query()
            ->where('payable_type', PaymentEntry::TYPE_REFUND)
            ->where('direction', 'out')
            ->when($creatorId, fn ($q) => $q->whereIn('payable_id', Refund::query()->where('refunded_by', $creatorId)->select('id')))
            ->selectRaw('currency_id, rate_applied as rate, SUM(amount) as total')
            ->when($start, fn ($q) => $q->where('occurred_at', '>=', Carbon::instance($start)->utc()))
            ->when($end, fn ($q) => $q->where('occurred_at', '<=', Carbon::instance($end)->utc()))
            ->groupBy('currency_id', 'rate_applied')
            ->get()
            ->map(fn ($row) => (object) ['currency_id' => (int) $row->currency_id, 'rate' => $row->rate, 'total' => (int) $row->total]);
    }
}
