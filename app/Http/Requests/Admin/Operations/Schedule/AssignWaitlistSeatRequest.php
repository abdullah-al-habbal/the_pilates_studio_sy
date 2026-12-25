<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\AssignWaitlistSeatCommand;
use Illuminate\Foundation\Http\FormRequest;

final class AssignWaitlistSeatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['entry_id' => ['nullable', 'integer', 'min:1']];
    }

    public function toCommand(int $sessionId): AssignWaitlistSeatCommand
    {
        $entryId = $this->validated('entry_id');

        return new AssignWaitlistSeatCommand($sessionId, $entryId === null ? null : (int) $entryId, (int) $this->user()->id);
    }
}
