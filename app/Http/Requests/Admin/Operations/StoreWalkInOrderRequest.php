<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Models\MerchandiseOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreWalkInOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A retried request (same key, same admin) already created its walk-in user: the uniqueness
     * check would reject the retry for the very row it made. The handler replays the order.
     */
    private function isReplay(): bool
    {
        $key = $this->header('Idempotency-Key');

        return filled($key) && MerchandiseOrder::query()
            ->where('purchase_idempotency_key', $key)
            ->where('created_by', $this->user()?->id)
            ->exists();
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
                $this->isReplay() ? 'nullable' : Rule::unique('users', 'phone_number')->whereNull('deleted_at'),
            ],
            'email' => [
                'nullable',
                'email',
                'max:255',
                $this->isReplay() ? 'nullable' : Rule::unique('users', 'email')->whereNull('deleted_at'),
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
