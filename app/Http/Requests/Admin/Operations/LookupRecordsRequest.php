<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Records\Lookup;

final class LookupRecordsRequest extends RecordsRequest
{
    public function lookup(): Lookup
    {
        return $this->screen()->lookups()[(string) $this->route('lookup')] ?? abort(404);
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
