<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Models\ClassSession;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

#[UseModel(WaitlistEntry::class)]
class WaitlistEntryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'class_session_id' => ClassSession::factory(),
            'user_id' => User::factory(),
            'status' => WaitlistEntryStatusEnum::WAITING->value,
            'joined_at' => now(),
        ];
    }

    public function status(WaitlistEntryStatusEnum $status): static
    {
        return $this->state(fn () => [
            'status' => $status->value,
            'resolved_at' => $status->isLive() ? null : now(),
        ]);
    }
}
