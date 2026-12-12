<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use Illuminate\Validation\Rule;

final class ClassPreviewRequest extends ClassUpsertRequest
{
    /**
     * `class_id` marks an edit: the preview then reports what saving would do to that class's sessions.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'class_id' => ['nullable', 'integer', 'min:1', Rule::exists('classes', 'id')->whereNull('deleted_at')],
        ];
    }
}
