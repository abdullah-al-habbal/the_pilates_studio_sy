<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use Illuminate\Foundation\Http\FormRequest;

final class GetExchangeRateHistoryRequest extends FormRequest
{
    /** The finance.view-rate-audits gate is enforced in the Action, which returns the standard JSON 403. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    public function page(): int
    {
        return $this->filled('page') ? $this->integer('page') : 1;
    }
}
