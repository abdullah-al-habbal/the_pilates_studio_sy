<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Commands\Admin\Operations\RecordExpenseCommand;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

final class RecordExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category_name' => ['required', 'string', 'max:255'],
            'currency_id' => ['required_without:payments', 'nullable', 'integer', 'exists:currencies,id'],
            'amount' => ['required_without:payments', 'nullable', 'integer', 'min:1'],
            'payments' => ['nullable', 'array', 'max:50'],
            'payments.*.currency_id' => ['required_with:payments', 'integer'],
            'payments.*.amount' => ['required_with:payments', 'integer', 'min:1'],
            'payments.*.rate' => ['nullable'],
            'payments.*.rate_reason' => ['nullable', 'string', 'max:500'],
            'rates_token' => ['nullable', 'string', 'size:64'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'date' => ['nullable', 'date'],
        ];
    }

    public function toCommand(): RecordExpenseCommand
    {
        return RecordExpenseCommand::fromRequest(
            request: $this,
            recordedBy: (int) Auth::id(),
        );
    }
}
