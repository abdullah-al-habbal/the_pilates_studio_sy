<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

final class SetTestimonialVisibilityRequest extends TestimonialRequest
{
    public function rules(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }
}
