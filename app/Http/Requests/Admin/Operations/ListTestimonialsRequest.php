<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Commands\Admin\Operations\ListTestimonialsCommand;
use App\Records\Screen;
use Illuminate\Validation\Rule;

final class ListTestimonialsRequest extends TestimonialRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'shown', 'hidden'])],
            'sort' => ['nullable', Rule::in(['order', 'newest', 'oldest'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in(Screen::PAGE_SIZES)],
        ];
    }

    public function toCommand(): ListTestimonialsCommand
    {
        return new ListTestimonialsCommand(
            search: (string) $this->validated('search'),
            status: $this->validated('status') ?? 'all',
            sort: $this->validated('sort') ?? 'order',
            page: (int) ($this->validated('page') ?? 1),
            perPage: (int) ($this->validated('per_page') ?? Screen::PER_PAGE),
        );
    }
}
