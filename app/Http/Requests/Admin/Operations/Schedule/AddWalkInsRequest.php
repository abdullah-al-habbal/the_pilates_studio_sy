<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations\Schedule;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AddWalkInsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1', 'max:500'],
            'user_ids.*' => ['integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
        ];
    }

    /** @return list<int> each once */
    public function userIds(): array
    {
        return array_values(array_unique(array_map(intval(...), $this->validated('user_ids'))));
    }
}
