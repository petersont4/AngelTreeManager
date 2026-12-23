<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An empty print run. To print tags, use PrintRun::start() or PrintRun::startBags(), which also
 * give every tag its barcode.
 *
 * @extends Factory<PrintRun>
 */
class PrintRunFactory extends Factory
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
            'location_id' => Location::factory(),
            'user_id' => User::factory(),
        ];
    }

    /** Bag tags stay with the organization, so their runs have no location. */
    public function forBags(): static
    {
        return $this->state(['location_id' => null]);
    }

    public function cancelled(): static
    {
        return $this->state(['cancelled_at' => now()]);
    }
}
