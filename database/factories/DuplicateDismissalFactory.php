<?php

namespace Database\Factories;

use App\Models\DuplicateDismissal;
use App\Models\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DuplicateDismissal>
 */
class DuplicateDismissalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'person_id' => Person::factory(),
            'other_person_id' => Person::factory(),
        ];
    }
}
