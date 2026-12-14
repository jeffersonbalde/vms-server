<?php

namespace Database\Factories;

use App\Enums\Concern;
use App\Models\Person;
use App\Models\PersonConcern;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PersonConcern>
 */
class PersonConcernFactory extends Factory
{
    /**
     * Define the model's default state: a concern not yet resolved.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'person_id' => Person::factory(),
            'concern' => fake()->randomElement(Concern::cases()),
            'noted_at' => now(),
        ];
    }

    public function resolved(): static
    {
        return $this->state(['resolved_at' => now()]);
    }
}
