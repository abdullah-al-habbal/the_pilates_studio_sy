<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Models\CenterMerchandise;
use App\Support\Operations\DatabaseSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** Items of the shop, one page at a time. */
final readonly class GetStoreItemsHandler
{
    public function handle(string $search, int $page, int $perPage): LengthAwarePaginator
    {
        $query = CenterMerchandise::query()->with(['category', 'prices'])->orderBy('id');
        DatabaseSearch::apply($query, ['name', 'category.name'], $search);

        return $query->paginate($perPage, page: $page);
    }
}
