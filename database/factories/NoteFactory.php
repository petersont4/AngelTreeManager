<?php

namespace Database\Factories;

use App\Enums\NoteType;
use App\Models\Child;
use App\Models\Household;
use App\Models\Note;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Note>
 */
class NoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'household_id' => Household::factory(),
            'type' => NoteType::Registration,
            'body' => fake()->sentence(),
            'user_id' => User::factory(),
        ];
    }

    /** About a child, instead of a household. */
    public function forChild(Child $child): static
    {
        return $this->state(['household_id' => null, 'child_id' => $child->id]);
    }
}
