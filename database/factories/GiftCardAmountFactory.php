<?php

namespace Database\Factories;

use App\Models\GiftCardAmount;
use App\Models\ProgramYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GiftCardAmount>
 */
class GiftCardAmountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'program_year_id' => ProgramYear::factory(),
            'people' => 1,
            'amount' => 25,
        ];
    }
}
