<?php

namespace Database\Factories;

use App\Enums\ClubExpenseStatusEnum;
use App\Enums\Finance\PaymentDirectionEnum;
use App\Models\ClubExpense;
use App\Models\ClubExpenseCategory;
use App\Models\Currency;
use App\Models\PaymentEntry;
use App\Models\User;
use Database\Factories\Concerns\MirrorsToLedger;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

#[UseModel(ClubExpense::class)]
class ClubExpenseFactory extends Factory
{
    use MirrorsToLedger;

    public function configure(): static
    {
        return $this->afterCreating(function (ClubExpense $expense): void {
            static::mirrorToLedger(
                PaymentEntry::TYPE_CLUB_EXPENSE,
                PaymentDirectionEnum::OUT,
                $expense->id,
                $expense->amount,
                $expense->currency_id,
                $expense->expense_date,
                $expense->recorded_by,
            );
        });
    }

    public function definition(): array
    {
        return [
            'category_id' => ClubExpenseCategory::factory(),
            'currency_id' => Currency::factory()->active(),
            'amount' => $this->faker->numberBetween(100, 5000),
            'notes' => $this->faker->optional()->sentence(),
            'recorded_by' => User::factory(),
            'expense_date' => $this->faker->dateTimeBetween('-2 months', 'now'),
            'status' => ClubExpenseStatusEnum::PENDING,
            'approved_by' => null,
            'approved_at' => null,
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
        ];
    }
}
