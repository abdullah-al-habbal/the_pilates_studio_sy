<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Delete and show need only the permission; the other testimonial requests add their rules. */
class TestimonialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('testimonials.manage');
    }

    public function rules(): array
    {
        return [];
    }
}
