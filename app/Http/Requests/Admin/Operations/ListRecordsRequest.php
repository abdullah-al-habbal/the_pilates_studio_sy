<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

final class ListRecordsRequest extends RecordsRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'filters' => ['nullable', 'array'],
            'filters.*' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
