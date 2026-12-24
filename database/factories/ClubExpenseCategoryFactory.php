<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ClubExpenseCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ClubExpenseCategory> */
class ClubExpenseCategoryFactory extends Factory
{
    protected $model = ClubExpenseCategory::class;

    public function definition(): array
    {
        return ['name' => $this->faker->unique()->words(3, true)];
    }
}
