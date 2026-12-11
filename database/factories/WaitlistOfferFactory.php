<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Waitlist\WaitlistOfferStatusEnum;
use App\Models\WaitlistEntry;
use App\Models\WaitlistOffer;
use App\Models\WaitlistVacancy;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

#[UseModel(WaitlistOffer::class)]
class WaitlistOfferFactory extends Factory
{
    public function definition(): array
    {
        return [
            'vacancy_id' => WaitlistVacancy::factory(),
            'entry_id' => WaitlistEntry::factory(),
            'status' => WaitlistOfferStatusEnum::PENDING->value,
            'offered_at' => now(),
            'expires_at' => now()->addMinutes(30),
        ];
    }
}
