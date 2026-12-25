<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\UpdateSessionCapacityCommand;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateSessionCapacityRequest extends FormRequest
{
    public const MAX = 500;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'capacity' => ['required', 'integer', 'min:1', 'max:' . self::MAX],
            'reason' => ['required', 'string', 'max:500'],
            // The capacity the person was looking at.
            'current' => ['nullable', 'integer'],
        ];
    }

    public function toCommand(int $sessionId): UpdateSessionCapacityCommand
    {
        return new UpdateSessionCapacityCommand(
            sessionId: $sessionId,
            capacity: (int) $this->validated('capacity'),
            reason: $this->validated('reason'),
            current: $this->validated('current') === null ? null : (int) $this->validated('current'),
        );
    }
}
