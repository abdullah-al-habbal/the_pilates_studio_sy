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

    public function forSession(ClassSession $session): static
    {
        return $this->state(fn () => ['class_session_id' => $session->id]);
    }

    public function forUser(User $user): static
    {
        return $this->state(fn () => ['user_id' => $user->id]);
    }

    public function offered(): static
    {
        return $this->status(WaitlistEntryStatusEnum::OFFERED);
    }

    public function addedByStaff(User $admin): static
    {
        return $this->state(fn () => ['added_by_admin_id' => $admin->id]);
    }

    public function status(WaitlistEntryStatusEnum $status): static
    {
        return $this->state(fn () => [
            'status' => $status->value,
            'resolved_at' => $status->isLive() ? null : now(),
        ]);
    }
}
