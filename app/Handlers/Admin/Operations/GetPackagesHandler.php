<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Models\Package;
use App\Support\Operations\DatabaseSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** Packages on sale, one page at a time. */
final readonly class GetPackagesHandler
{
    public function handle(string $search, int $page, int $perPage, ?int $onlyId = null): LengthAwarePaginator
    {
        $query = Package::query()->with('prices')->where('is_active', true)
            ->when($onlyId, fn ($rows) => $rows->whereKey($onlyId))
            ->orderBy('id');
        DatabaseSearch::apply($query, ['name'], $search);

        return $query->paginate($perPage, page: $page);
    }
}
