<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreWalkInOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'merchandise_id' => ['required', 'exists:center_merchandises,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'currency_id' => ['required_without:payments', 'nullable', 'exists:currencies,id'],
            'payments' => ['nullable', 'array', 'max:50'],
            'payments.*.currency_id' => ['required_with:payments', 'integer'],
            'payments.*.amount' => ['required_with:payments', 'integer', 'min:1'],
            'payments.*.rate' => ['nullable'],
            'payments.*.rate_reason' => ['nullable', 'string', 'max:500'],
            'rates_token' => ['nullable', 'string', 'size:64'],
            'fullname' => ['required', 'string', 'max:255'],
            'phone_number' => [
                'required',
                'string',
                'max:20',
                Rule::unique('users', 'phone_number')->whereNull('deleted_at'),
            ],
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('users', 'email')->whereNull('deleted_at'),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'phone_number.unique' => 'This phone number is already registered. Use the existing client dropdown instead.',
            'email.unique' => 'This email address is already registered to an active account.',
        ];
    }
}
