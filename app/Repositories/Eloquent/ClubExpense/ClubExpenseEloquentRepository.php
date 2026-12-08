<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\ClubExpense;

use App\Enums\ClubExpenseStatusEnum;
use App\Models\ClubExpense;
use App\Models\PaymentEntry;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class ClubExpenseEloquentRepository
{
    public function getTotalsByCurrency(
        ?CarbonInterface $start = null,
        ?CarbonInterface $end = null,
        ?int $creatorId = null,
    ): Collection {
        return PaymentEntry::query()
            ->join('club_expenses as x', 'x.id', '=', 'payment_entries.payable_id')
            ->where('payment_entries.payable_type', PaymentEntry::TYPE_CLUB_EXPENSE)
            ->where('payment_entries.direction', 'out')
            ->where('x.status', ClubExpenseStatusEnum::APPROVED->value)
            ->selectRaw('payment_entries.currency_id as currency_id, SUM(payment_entries.amount) as total')
            ->when($creatorId, fn ($q) => $q->where('x.recorded_by', $creatorId))
            ->when($start, fn ($q) => $q->whereDate('x.expense_date', '>=', $start->toDateString()))
            ->when($end, fn ($q) => $q->whereDate('x.expense_date', '<=', $end->toDateString()))
            ->groupBy('payment_entries.currency_id')
            ->get()
            ->keyBy('currency_id');
    }

    /**
     * Approved expense lines per currency AND applied rate (null rate = legacy line, not convertible).
     *
     * @return Collection<int, object{currency_id: int, rate: ?string, total: int}>
     */
    public function getTotalsByCurrencyAndRate(
        ?CarbonInterface $start = null,
        ?CarbonInterface $end = null,
        ?int $creatorId = null,
    ): Collection {
        return PaymentEntry::query()
            ->join('club_expenses as x', 'x.id', '=', 'payment_entries.payable_id')
            ->where('payment_entries.payable_type', PaymentEntry::TYPE_CLUB_EXPENSE)
            ->where('payment_entries.direction', 'out')
            ->where('x.status', ClubExpenseStatusEnum::APPROVED->value)
            ->selectRaw('payment_entries.currency_id as currency_id, payment_entries.rate_applied as rate, SUM(payment_entries.amount) as total')
            ->when($creatorId, fn ($q) => $q->where('x.recorded_by', $creatorId))
            ->when($start, fn ($q) => $q->whereDate('x.expense_date', '>=', $start->toDateString()))
            ->when($end, fn ($q) => $q->whereDate('x.expense_date', '<=', $end->toDateString()))
            ->groupBy('payment_entries.currency_id', 'payment_entries.rate_applied')
            ->get()
            ->map(fn ($row) => (object) ['currency_id' => (int) $row->currency_id, 'rate' => $row->rate, 'total' => (int) $row->total]);
    }

    public function create(array $data): ClubExpense
    {
        return ClubExpense::create($data);
    }

    public function getBreakdownByDate(string $date): Collection
    {
        return ClubExpense::query()
            ->where('expense_date', $date)
            ->whereIn('status', [
                ClubExpenseStatusEnum::PENDING->value,
                ClubExpenseStatusEnum::APPROVED->value,
            ])
            ->with(['category', 'paymentEntries'])
            ->get()
            ->groupBy('category_id')
            ->map(fn ($group) => [
                'category_name' => $group->first()->category?->name,
                'total_amount' => $group->flatMap->paymentEntries->sum('amount'),
                'by_currency' => $group->flatMap->paymentEntries
                    ->groupBy('currency_id')
                    ->map(fn ($lines, $currencyId) => [
                        'currency_id' => (int) $currencyId,
                        'currency_code' => $lines->first()->currency_code,
                        'amount' => (int) $lines->sum('amount'),
                    ])->values(),
            ])
            ->values();
    }
}
