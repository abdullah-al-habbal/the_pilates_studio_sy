<?php

namespace Database\Factories;

use App\Enums\Finance\PaymentDirectionEnum;
use App\Models\Booking;
use App\Models\Currency;
use App\Models\MerchandiseOrder;
use App\Models\PaymentEntry;
use App\Models\Refund;
use App\Models\User;
use Database\Factories\Concerns\MirrorsToLedger;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

#[UseModel(Refund::class)]
class RefundFactory extends Factory
{
    use MirrorsToLedger;

    public function configure(): static
    {
        return $this->afterCreating(function (Refund $refund): void {
            static::mirrorToLedger(
                PaymentEntry::TYPE_REFUND,
                PaymentDirectionEnum::OUT,
                $refund->id,
                $refund->amount,
                $refund->currency_id,
                $refund->refunded_at,
                $refund->refunded_by,
            );
        });
    }

    public function definition(): array
    {
        $refundableType = $this->faker->randomElement([
            Booking::class,
            MerchandiseOrder::class,
        ]);

        return [
            'refundable_type' => (new $refundableType)->getTable(),
            'refundable_id' => $refundableType::factory(),
            'user_id' => User::factory(),
            'currency_id' => Currency::factory()->active(),
            'amount' => $this->faker->numberBetween(500, 20000),
            'reason' => $this->faker->optional()->sentence(),
            'refunded_by' => User::factory(),
            'refunded_at' => now(),
        ];
    }
}
