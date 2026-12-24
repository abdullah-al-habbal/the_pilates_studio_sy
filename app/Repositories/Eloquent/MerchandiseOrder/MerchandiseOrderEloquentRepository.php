<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\MerchandiseOrder;

use App\Models\CenterMerchandise;
use App\Models\MerchandiseOrder;
use App\Models\PaymentEntry;
use App\Services\Finance\Payments\ExactMath;
use Brick\Math\BigRational;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MerchandiseOrderEloquentRepository
{
    public function __construct(
        private readonly MerchandiseOrder $model,
    ) {}

    public function create(array $data): MerchandiseOrder
    {
        return $this->model->create($data);
    }

    public function findOrFail(int $id): MerchandiseOrder
    {
        return $this->model->newQuery()->findOrFail($id);
    }

    public function delete(int $id): bool
    {
        return (bool) $this->model->where('id', $id)->delete();
    }

    public function getRevenueByCurrency(
        ?CarbonInterface $startDate = null,
        ?CarbonInterface $endDate = null,
        ?int $creatorId = null,
    ): Collection {
        return $this->ledgerOrders($startDate, $endDate, $creatorId)
            ->selectRaw('payment_entries.currency_id as currency_id, SUM(payment_entries.amount) as total, COUNT(*) as count')
            ->groupBy('payment_entries.currency_id')
            ->get()
            ->map(fn ($item) => (object) [
                'currency_id' => (int) $item->currency_id,
                'total_revenue' => (int) $item->total,
                'order_count' => (int) $item->count,
            ]);
    }

    /**
     * Revenue per currency AND applied rate, for exact base conversion (see LedgerBaseValueService).
     *
     * @return Collection<int, object{currency_id: int, rate: ?string, total: int}>
     */
    public function getRevenueByCurrencyAndRate(
        ?CarbonInterface $startDate = null,
        ?CarbonInterface $endDate = null,
        ?int $creatorId = null,
    ): Collection {
        return $this->ledgerOrders($startDate, $endDate, $creatorId)
            ->selectRaw('payment_entries.currency_id as currency_id, payment_entries.rate_applied as rate, SUM(payment_entries.amount) as total')
            ->groupBy('payment_entries.currency_id', 'payment_entries.rate_applied')
            ->get()
            ->map(fn ($row) => (object) ['currency_id' => (int) $row->currency_id, 'rate' => $row->rate, 'total' => (int) $row->total]);
    }

    /**
     * Incoming ledger lines of live (not soft-deleted) merchandise orders.
     */
    private function ledgerOrders(?CarbonInterface $startDate, ?CarbonInterface $endDate, ?int $creatorId): Builder
    {
        return PaymentEntry::query()
            ->join('merchandise_orders as o', 'o.id', '=', 'payment_entries.payable_id')
            ->where('payment_entries.payable_type', PaymentEntry::TYPE_MERCHANDISE_ORDER)
            ->where('payment_entries.direction', 'in')
            ->whereNull('o.deleted_at')
            ->when($creatorId, fn ($q) => $q->where('o.created_by', $creatorId))
            ->when($startDate, fn ($q) => $q->where('o.ordered_at', '>=', Carbon::instance($startDate)->utc()))
            ->when($endDate, fn ($q) => $q->where('o.ordered_at', '<=', Carbon::instance($endDate)->utc()));
    }

    public function getTotalCount(?CarbonInterface $startDate = null, ?CarbonInterface $endDate = null, ?int $creatorId = null): int
    {
        return MerchandiseOrder::query()
            ->when($creatorId, fn ($q) => $q->where('created_by', $creatorId))
            ->when($startDate, fn ($q) => $q->where('ordered_at', '>=', Carbon::instance($startDate)->utc()))
            ->when($endDate, fn ($q) => $q->where('ordered_at', '<=', Carbon::instance($endDate)->utc()))
            ->count();
    }

    /**
     * Best-selling items, each listed once. Amounts of different currencies cannot be compared as numbers, so
     * items are ranked by base-currency value at each payment's own rate; `revenue` keeps the amounts as paid
     * (currency id => amount). A payment without a known rate is shown but adds nothing to the rank.
     *
     * @return Collection<int, object{merchandise_id: int, name: mixed, quantity: int, revenue: array<int, int>}>
     */
    public function getTopSellingSummary(
        int $limit = 5,
        ?CarbonInterface $startDate = null,
        ?CarbonInterface $endDate = null,
    ): Collection {
        $top = $this->ledgerOrders($startDate, $endDate, null)
            ->selectRaw('o.merchandise_id as merchandise_id, payment_entries.currency_id as currency_id, payment_entries.rate_applied as rate, SUM(payment_entries.amount) as total')
            ->groupBy('o.merchandise_id', 'payment_entries.currency_id', 'payment_entries.rate_applied')
            ->orderBy('payment_entries.currency_id')
            ->get()
            ->groupBy('merchandise_id')
            ->map(fn (Collection $lines, int $merchandiseId): object => (object) [
                'merchandise_id' => $merchandiseId,
                'revenue' => $lines->groupBy('currency_id')->map(fn (Collection $paid): int => (int) $paid->sum('total'))->all(),
                'value' => ExactMath::sum($lines
                    ->filter(fn (PaymentEntry $line): bool => $line->rate !== null)
                    ->map(fn (PaymentEntry $line): BigRational => ExactMath::value((int) $line->total, (string) $line->rate))),
            ])
            ->sort(fn (object $a, object $b): int => $b->value->compareTo($a->value))
            ->take($limit);

        // The units of the very orders whose payments are added up in `revenue`; a split payment is still one order.
        $units = MerchandiseOrder::query()
            ->whereIn('id', $this->ledgerOrders($startDate, $endDate, null)->select('o.id'))
            ->whereIn('merchandise_id', $top->keys())
            ->groupBy('merchandise_id')
            ->selectRaw('merchandise_id, SUM(quantity) as units')
            ->pluck('units', 'merchandise_id');

        $items = CenterMerchandise::query()->findMany($top->keys())->keyBy('id');

        return $top->map(fn (object $item): object => (object) [
            'merchandise_id' => $item->merchandise_id,
            'name' => $items->get($item->merchandise_id)?->name ?? [],
            'quantity' => (int) ($units[$item->merchandise_id] ?? 0),
            'revenue' => $item->revenue,
        ])->values();
    }
}
