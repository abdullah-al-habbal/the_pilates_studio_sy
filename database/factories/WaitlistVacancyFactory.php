<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Waitlist\WaitlistVacancyModeEnum;
use App\Enums\Waitlist\WaitlistVacancySourceEnum;
use App\Enums\Waitlist\WaitlistVacancyStatusEnum;
use App\Models\ClassSession;
use App\Models\WaitlistVacancy;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

#[UseModel(WaitlistVacancy::class)]
class WaitlistVacancyFactory extends Factory
{
    public function urgent(): static
    {
        return $this->state(fn () => ['mode' => WaitlistVacancyModeEnum::URGENT->value]);
    }

    public function definition(): array
    {
        return [
            'class_session_id' => ClassSession::factory(),
            'source' => WaitlistVacancySourceEnum::CANCELLATION->value,
            'mode' => WaitlistVacancyModeEnum::AUTO->value,
            'status' => WaitlistVacancyStatusEnum::OPEN->value,
            'waiting_count_at_open' => 1,
            'required_minutes_at_open' => 90,
            'opened_at' => now(),
        ];
    }
}
