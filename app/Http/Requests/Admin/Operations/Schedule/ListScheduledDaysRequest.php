<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations\Schedule;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class ListScheduledDaysRequest extends FormRequest
{
    /** What a calendar shows at once, with room to spare. */
    private const MAX_DAYS = 62;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function from(): string
    {
        return $this->validated('from');
    }

    public function until(): string
    {
        return min($this->validated('until'), CarbonImmutable::parse($this->from())->addDays(self::MAX_DAYS)->toDateString());
    }
}
