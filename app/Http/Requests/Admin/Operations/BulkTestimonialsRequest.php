<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Handlers\Admin\Operations\ListTestimonialsHandler;

/** The rows selected on one page. */
final class BulkTestimonialsRequest extends TestimonialRequest
{
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'max:' . ListTestimonialsHandler::PER_PAGE],
            'ids.*' => ['integer', 'distinct'],
        ];
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_values(array_map(intval(...), $this->validated('ids')));
    }
}
