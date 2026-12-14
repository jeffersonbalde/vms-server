<?php

namespace Database\Factories;

use App\Enums\Affiliation;
use App\Models\AffiliationChange;
use App\Models\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AffiliationChange>
 */
class AffiliationChangeFactory extends Factory
{
    /**
     * Define the model's default state: a change from the first group to the second.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'person_id' => Person::factory(),
            'from_affiliation' => Affiliation::GroupOneFirm,
            'to_affiliation' => Affiliation::GroupTwoFirm,
            'changed_at' => now(),
        ];
    }
}
