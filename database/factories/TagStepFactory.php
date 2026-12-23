<?php

namespace Database\Factories;

use App\Enums\TagStepType;
use App\Models\Location;
use App\Models\PrintRun;
use App\Models\TagStep;
use App\Models\User;
use App\Models\Wish;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TagStep>
 */
class TagStepFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'wish_id' => Wish::factory(),
            'user_id' => User::factory(),
            // Only a printed tag can be scanned, so print it first.
            'print_run_id' => function (array $attributes) {
                $wishes = Wish::query()->whereKey($attributes['wish_id'])->get();

                return PrintRun::start(
                    $wishes->sole()->child->household->programYear,
                    Location::factory()->create(),
                    User::query()->findOrFail($attributes['user_id']),
                    $wishes,
                )->id;
            },
            'step' => TagStepType::Received,
        ];
    }

    public function needsReprint(): static
    {
        return $this->state(['step' => TagStepType::NeedsReprint]);
    }
}
