<?php

namespace Database\Factories;

use App\Models\Currency;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

#[UseModel(Currency::class)]
class CurrencyFactory extends Factory
{
    public function definition(): array
    {
        // Never a real ISO code: tests create USD/SYP themselves and a random real code collided
        // with them on the unique `code` column, failing roughly one full run in a few.
        do {
            $code = strtoupper($this->faker->lexify('???'));
        } while (Currency::query()->where('code', $code)->exists() || in_array($code, ['USD', 'SYP', 'EUR', 'TRY'], true));

        return [
            'code' => $code,
            'name' => ['en' => $code, 'ar' => $code],
            'symbol' => '$',
            'decimal_places' => 2,
            'exchange_rate' => 1.0,
            'is_active' => true,
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => ['is_active' => true]);
    }
}
