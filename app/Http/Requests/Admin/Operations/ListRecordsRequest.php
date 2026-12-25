<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

final class ListRecordsRequest extends ListPageRequest
{
    use NamesRecordsScreen;

    protected function filterRules(): array
    {
        return [
            'filters' => ['nullable', 'array'],
            'filters.*' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', 'max:50'],
        ];
    }
}
