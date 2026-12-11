<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Commands\Finance\UpdateExchangeRateCommand;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

final class UpdateExchangeRateRequest extends FormRequest
{
    /** The finance.override-rates gate is enforced in the Action, which returns the standard JSON 403. */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Exact limits (> 0, max decimals, size) are enforced by ExactMath::normalizeRate().
        return [
            'rate' => ['required', 'regex:/^\d+(\.\d+)?$/', 'max:32'],
            'expected_rate' => ['nullable', 'regex:/^\d+(\.\d+)?$/', 'max:32'],
        ];
    }

    public function toCommand(int $currencyId): UpdateExchangeRateCommand
    {
        return new UpdateExchangeRateCommand(
            currencyId: $currencyId,
            rate: trim((string) $this->input('rate')),
            actorId: (int) Auth::id(),
            expectedRate: $this->filled('expected_rate') ? trim((string) $this->input('expected_rate')) : null,
            ip: $this->ip(),
        );
    }
}
