<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Enums\UserRoleEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GetClientWaitlistsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['client_id' => $this->route('userId')]);
    }

    public function rules(): array
    {
        return [
            'client_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->whereNull('deleted_at')->where('role', UserRoleEnum::CUSTOMER->value),
            ],
        ];
    }
}
