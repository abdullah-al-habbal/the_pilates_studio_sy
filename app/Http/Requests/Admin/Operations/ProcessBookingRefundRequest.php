<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use Illuminate\Foundation\Http\FormRequest;

class ProcessBookingRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('amount') && $this->amount === '') {
            $this->merge(['amount' => null]);
        }
    }

    public function rules(): array
    {
        return [
            'amount' => ['nullable', 'integer', 'min:1'],
            'target.kind' => ['nullable', 'in:whole_base,full_remaining'],
            'target.amount' => ['nullable', 'integer', 'min:1'],
            'lines' => ['nullable', 'array', 'max:50'],
            'lines.*.currency_id' => ['required_with:lines', 'integer'],
            'lines.*.amount' => ['required_with:lines', 'integer', 'min:1'],
            'lines.*.rate' => ['nullable'],
            'lines.*.rate_reason' => ['nullable', 'string', 'max:500'],
            'close_booking' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'rates_token' => ['nullable', 'string', 'size:64'],
        ];
    }
}
