<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Enums\ClubExpenseStatusEnum;
use App\Models\ClubExpense;
use App\Support\Operations\DatabaseSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** Expenses waiting for the main admin, newest first. */
final readonly class GetPendingExpensesHandler
{
    public function handle(string $search, int $page, int $perPage, ?int $onlyId = null): LengthAwarePaginator
    {
        $query = ClubExpense::query()
            ->with(['category', 'recordedBy', 'currency', 'paymentEntries' => fn ($entries) => $entries->orderBy('id')])
            ->where('status', ClubExpenseStatusEnum::PENDING)
            ->when($onlyId, fn ($rows) => $rows->whereKey($onlyId))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
        DatabaseSearch::apply($query, ['category.name', 'recordedBy.fullname', 'notes'], $search);

        $found = $query->paginate($perPage, page: $page);

        // Deciding on the last one of the last page must not leave an empty page.
        return $found->isEmpty() && $page > 1 ? $query->paginate($perPage, page: $found->lastPage()) : $found;
    }
}
