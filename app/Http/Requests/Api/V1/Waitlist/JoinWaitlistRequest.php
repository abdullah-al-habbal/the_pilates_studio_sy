<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Waitlist;

use Illuminate\Foundation\Http\FormRequest;

class JoinWaitlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'class_session_id' => ['required', 'integer', 'bail', 'exists:class_sessions,id'],
            'replace_entry_id' => ['nullable', 'integer'],
        ];
    }
}
