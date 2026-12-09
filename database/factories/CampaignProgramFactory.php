<?php

namespace Database\Factories;

use App\Models\Barangay;
use App\Models\CampaignProgram;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CampaignProgram>
 */
class CampaignProgramFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->sentence(3),
            'held_on' => fake()->dateTimeBetween('-3 months', '+1 month'),
            'barangay_id' => Barangay::factory(),
        ];
    }
}
