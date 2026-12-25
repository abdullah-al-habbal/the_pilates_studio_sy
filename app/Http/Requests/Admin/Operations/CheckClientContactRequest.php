<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use Illuminate\Foundation\Http\FormRequest;

final class CheckClientContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'field' => ['required', 'string', 'in:phone_number,email'],
            'value' => ['required', 'string', 'max:255'],
        ];
    }
}
