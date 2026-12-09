<?php

namespace Database\Factories;

use App\Enums\Affiliation;
use App\Enums\Sex;
use App\Models\Barangay;
use App\Models\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Person>
 */
class PersonFactory extends Factory
{
    /**
     * Define the model's default state: a living adult voter.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'sex' => fake()->randomElement(Sex::cases()),
            'recorded_age' => fake()->numberBetween(25, 70),
            'barangay_id' => Barangay::factory(),
            'purok' => fake()->numberBetween(1, 7),
            'affiliation' => fake()->randomElement([Affiliation::GroupOneFirm, Affiliation::GroupOneLeaning, Affiliation::Neutral, Affiliation::GroupTwoLeaning, Affiliation::GroupTwoFirm]),
            'consented_at' => now(),
        ];
    }

    public function male(): static
    {
        return $this->state(['sex' => Sex::Male]);
    }

    public function female(): static
    {
        return $this->state(['sex' => Sex::Female]);
    }

    public function minor(): static
    {
        return $this->state(['recorded_age' => 10, 'affiliation' => null]);
    }

    public function deceased(): static
    {
        return $this->state(['is_deceased' => true, 'affiliation' => null]);
    }
}
