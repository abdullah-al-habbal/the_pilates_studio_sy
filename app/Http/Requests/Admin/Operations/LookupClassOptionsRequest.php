<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use Illuminate\Validation\Rule;

final class LookupClassOptionsRequest extends ListPageRequest
{
    protected function filterRules(): array
    {
        return ['type' => ['required', Rule::in(['instructor', 'category'])]];
    }
}
