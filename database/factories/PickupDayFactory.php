<?php

namespace Database\Factories;

use App\Models\PickupDay;
use App\Models\ProgramYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PickupDay>
 */
class PickupDayFactory extends Factory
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
            'date' => fn (array $attributes) => ProgramYear::query()->findOrFail($attributes['program_year_id'])->return_deadline->addWeek(),
            'opens_at' => '09:00',
            'closes_at' => '14:00',
        ];
    }
}
