<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Models\ForgottenAngel;
use App\Models\PrintRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Without any copies. To print some, use PrintRun::startForgottenAngels(), or add ->has(ForgottenAngelTag::factory(), 'tags').
 *
 * @extends Factory<ForgottenAngel>
 */
class ForgottenAngelFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $age = fake()->numberBetween(0, 10);

        return [
            'print_run_id' => PrintRun::factory(),
            'gender' => fake()->randomElement([Gender::Girl, Gender::Boy, null]),
            'age_from' => $age,
            'age_to' => fake()->boolean() ? $age + 2 : null,
            'wish' => fake()->randomElement(['Art set', 'Basketball', 'Board game', 'Building blocks', 'Stuffed animal', 'Warm blanket']),
        ];
    }
}
