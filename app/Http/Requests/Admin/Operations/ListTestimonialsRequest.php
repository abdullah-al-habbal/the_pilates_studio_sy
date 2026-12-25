<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Commands\Admin\Operations\ListTestimonialsCommand;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class ListTestimonialsRequest extends ListPageRequest
{
    public function authorize(): bool
    {
        return Gate::allows('testimonials.manage');
    }

    protected function filterRules(): array
    {
        return [
            'status' => ['nullable', Rule::in(['all', 'shown', 'hidden'])],
            'sort' => ['nullable', Rule::in(['order', 'newest', 'oldest'])],
        ];
    }

    public function toCommand(): ListTestimonialsCommand
    {
        return new ListTestimonialsCommand(
            search: $this->search(),
            status: $this->validated('status') ?? 'all',
            sort: $this->validated('sort') ?? 'order',
            page: $this->page(),
            perPage: $this->perPage(),
        );
    }
}
