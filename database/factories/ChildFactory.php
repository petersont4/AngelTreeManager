<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Models\Child;
use App\Models\Household;
use App\Models\Wish;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Child>
 */
class ChildFactory extends Factory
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
            'last_name' => fn (array $attributes) => Household::query()->findOrFail($attributes['household_id'])->guardian_last_name,
            'birthday' => fake()->dateTimeBetween('-12 years +1 day', '-2 months')->format('Y-m-d'),
            'gender' => fake()->randomElement([Gender::Girl, Gender::Boy]),
            'first_name' => fn (array $attributes) => fake()->firstName(match ($attributes['gender']) {
                Gender::Girl, Gender::Girl->value => 'female',
                Gender::Boy, Gender::Boy->value => 'male',
                default => null,
            }),
            'shirt_size' => fn (array $attributes) => self::sizes($attributes['birthday'])[0],
            'pants_size' => fn (array $attributes) => self::sizes($attributes['birthday'])[1],
            'shoe_size' => fn (array $attributes) => self::sizes($attributes['birthday'])[2],
        ];
    }

    /** With every wish filled in, so there is a tag for each. */
    public function withWishes(): static
    {
        return $this->has(
            Wish::factory()->count(Child::WISHES)->sequence(fn ($sequence) => ['position' => $sequence->index % Child::WISHES + 1]),
            'wishes',
        );
    }

    /**
     * A shirt, pants and shoe size that suit the child's age.
     *
     * @return array{string, string, string}
     */
    private static function sizes(string $birthday): array
    {
        $age = (int) Carbon::parse($birthday)->diffInYears(today());

        return match (true) {
            $age < 1 => ['9 months', '9 months', 'Infant 3'],
            $age < 5 => [($age + 1).'T', ($age + 1).'T', 'Toddler '.($age + 4)],
            $age < 8 => ['Youth S', (string) ($age + 1), 'Youth '.($age + 6)],
            $age < 10 => ['Youth M', (string) ($age + 1), 'Youth '.($age - 6)],
            default => ['Youth L', (string) ($age + 2), 'Youth '.($age - 6)],
        };
    }
}
