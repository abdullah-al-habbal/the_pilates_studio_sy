<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\ClubExpenseCategory;

use App\Models\ClubExpenseCategory;
use App\Support\Operations\DatabaseSearch;

final class ClubExpenseCategoryEloquentRepository
{
    public function firstOrCreateByName(string $name): ClubExpenseCategory
    {
        return ClubExpenseCategory::firstOrCreate(
            ['name' => $name],
            ['name' => $name],
        );
    }

    /** @return list<string> the first names that match, in alphabetical order */
    public function searchNames(string $search, int $limit): array
    {
        $query = ClubExpenseCategory::query()->orderBy('name')->limit($limit);
        DatabaseSearch::apply($query, ['name'], $search);

        return $query->pluck('name')->all();
    }
}
