<?php

namespace Database\Factories;

use App\Enums\VisitResult;
use App\Models\Person;
use App\Models\PersonVisit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PersonVisit>
 */
class PersonVisitFactory extends Factory
{
    /**
     * Define the model's default state: a visit that met the person.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'person_id' => Person::factory(),
            'result' => VisitResult::Met,
            'visited_at' => now(),
        ];
    }
}
