<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations\Schedule;

use App\Http\Requests\Admin\Operations\ListPageRequest;
use App\Queries\Admin\Operations\Schedule\GetDailySessionsQuery;
use App\Support\Time\StudioTime;

final class ListDailySessionsRequest extends ListPageRequest
{
    public const PER_PAGE = 10;

    protected function filterRules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'instructor_id' => ['nullable', 'integer', 'exists:instructors,id'],
            'category_id' => ['nullable', 'integer', 'exists:class_categories,id'],
        ];
    }

    public function toQuery(): GetDailySessionsQuery
    {
        $id = fn (string $name): ?int => $this->validated($name) === null ? null : (int) $this->validated($name);

        return new GetDailySessionsQuery(
            date: $this->validated('date') ?? StudioTime::now()->toDateString(),
            perPage: $this->perPage(),
            page: $this->page(),
            instructorId: $id('instructor_id'),
            categoryId: $id('category_id'),
        );
    }
}
