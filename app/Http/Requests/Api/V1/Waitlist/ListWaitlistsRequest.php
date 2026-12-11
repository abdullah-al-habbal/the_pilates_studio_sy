<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Waitlist;

use Illuminate\Foundation\Http\FormRequest;

class ListWaitlistsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['nullable', 'string', 'in:active,history,both'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'status' => ['nullable', 'array'],
            'status.*' => ['string', 'max:40'],
            'search' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'class_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'has_offer' => ['nullable', 'boolean'],
        ];
    }

    public function getType(): string
    {
        return (string) $this->input('type', 'both');
    }

    public function getPerPage(): int
    {
        return (int) $this->input('per_page', 20);
    }

    /** @return array<string, mixed> */
    public function getFilters(): array
    {
        return array_filter($this->validated(), static fn (mixed $value, string $key): bool => ! in_array($key, ['type', 'per_page'], true), ARRAY_FILTER_USE_BOTH);
    }
}
