<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Commands\Admin\Operations\ListClassesCommand;
use App\Enums\ClassStatusEnum;
use Illuminate\Validation\Rule;

final class ListClassesRequest extends ListPageRequest
{
    protected function filterRules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(ClassStatusEnum::class)],
            'instructor_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'deleted' => ['nullable', Rule::in(['active', 'deleted', 'all'])],
            'upcoming' => ['nullable', Rule::in(['yes', 'no'])],
            'sort' => ['nullable', Rule::in(ListClassesCommand::SORTS)],
        ];
    }

    public function toCommand(): ListClassesCommand
    {
        return new ListClassesCommand(
            search: $this->search(),
            status: $this->validated('status'),
            instructorId: $this->validated('instructor_id') === null ? null : (int) $this->validated('instructor_id'),
            categoryId: $this->validated('category_id') === null ? null : (int) $this->validated('category_id'),
            deleted: $this->validated('deleted') ?? 'active',
            upcoming: $this->validated('upcoming'),
            sort: $this->validated('sort') ?? 'newest',
            page: $this->page(),
            perPage: $this->perPage(),
        );
    }
}
