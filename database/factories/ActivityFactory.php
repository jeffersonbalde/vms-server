<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\Barangay;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'held_on' => fake()->dateTimeBetween('-3 months'),
            'description' => fake()->sentence(),
            'barangay_id' => Barangay::factory(),
            'attendees' => fake()->numberBetween(5, 200),
        ];
    }

    public function opponent(): static
    {
        return $this->state(['is_opponent' => true]);
    }
}
