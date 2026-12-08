<?php

namespace Database\Factories;

use App\Enums\Finance\PaymentDirectionEnum;
use App\Models\CenterMerchandise;
use App\Models\Currency;
use App\Models\MerchandiseOrder;
use App\Models\PaymentEntry;
use App\Models\User;
use Database\Factories\Concerns\MirrorsToLedger;
use Illuminate\Database\Eloquent\Factories\Factory;

class MerchandiseOrderFactory extends Factory
{
    use MirrorsToLedger;

    public function configure(): static
    {
        return $this->afterCreating(function (MerchandiseOrder $order): void {
            static::mirrorToLedger(
                PaymentEntry::TYPE_MERCHANDISE_ORDER,
                PaymentDirectionEnum::IN,
                $order->id,
                $order->paid_amount,
                $order->currency_id,
                $order->ordered_at,
                $order->created_by,
            );
        });
    }

    public function definition(): array
    {
        return [
            'merchandise_id' => CenterMerchandise::factory(),
            'quantity' => $this->faker->numberBetween(1, 5),
            'customer_id' => User::factory(),
            'created_by' => null,
            'ordered_at' => $this->faker->dateTimeBetween('-2 months', 'now'),
            'currency_id' => Currency::factory()->active(),
            'paid_amount' => $this->faker->numberBetween(1000, 50000),
        ];
    }
}
