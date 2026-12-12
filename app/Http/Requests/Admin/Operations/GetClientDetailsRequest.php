<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Enums\UserRoleEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GetClientDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'client_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->whereNull('deleted_at')
                    ->where('role', UserRoleEnum::CUSTOMER->value),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'client_id.exists' => 'The selected client could not be found.',
            'client_id.integer' => 'Invalid client identifier.',
            'client_id.role' => 'The selected user is not a client.',
        ];
    }
}
