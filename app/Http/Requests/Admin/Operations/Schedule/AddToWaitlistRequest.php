<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\AddToWaitlistCommand;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AddToWaitlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'replace_entry_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function toCommand(int $sessionId): AddToWaitlistCommand
    {
        return new AddToWaitlistCommand(
            sessionId: $sessionId,
            userId: (int) $this->validated('user_id'),
            adminId: (int) $this->user()->id,
            replaceEntryId: $this->validated('replace_entry_id') === null ? null : (int) $this->validated('replace_entry_id'),
        );
    }
}
