<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\MerchandiseOrder;

use App\Models\CenterMerchandise;
use App\Models\MerchandiseOrder;
use App\Models\PaymentEntry;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

    public function getTopSellingSummary(
        int $limit = 5,
        ?CarbonInterface $startDate = null,
        ?CarbonInterface $endDate = null,
    ): Collection {
        return $this->ledgerOrders($startDate, $endDate, null)
            ->select([
                'o.merchandise_id as merchandise_id',
                'payment_entries.currency_id as currency_id',
                DB::raw('SUM(payment_entries.amount) as revenue'),
                DB::raw('COUNT(DISTINCT o.id) as orders_count'),
            ])
            ->groupBy('o.merchandise_id', 'payment_entries.currency_id')
            ->orderByDesc('revenue')
            ->limit($limit)
            ->get()
            ->map(function ($item) use ($startDate, $endDate) {
                // The units of the very orders whose payments are added up in `revenue`.
                $item->quantity = (int) MerchandiseOrder::query()
                    ->whereIn('id', $this->ledgerOrders($startDate, $endDate, null)
                        ->where('o.merchandise_id', $item->merchandise_id)
                        ->where('payment_entries.currency_id', $item->currency_id)
                        ->select('o.id'))
                    ->sum('quantity');

                $merch = CenterMerchandise::find($item->merchandise_id);
                $item->name = $merch?->name ?? [];

                return $item;
            });
    }
}
