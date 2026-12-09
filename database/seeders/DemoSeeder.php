<?php

namespace Database\Seeders;

use App\Enums\Affiliation;
use App\Enums\Sex;
use App\Models\Barangay;
use App\Models\Household;
use App\Models\Municipality;
use App\Models\Person;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Invented households for trying out the screens. Does nothing when people
 * are already recorded, and refuses to run in production.
 */
class DemoSeeder extends Seeder
{
    private const MALE_NAMES = ['Antonio', 'Benito', 'Carlo', 'Danilo', 'Edgar', 'Felix', 'Gerardo', 'Isidro', 'Jomar', 'Manuel', 'Nestor', 'Oscar', 'Ramon', 'Rodel', 'Victor'];

    private const FEMALE_NAMES = ['Analyn', 'Corazon', 'Divina', 'Elena', 'Flordeliza', 'Imelda', 'Josefa', 'Katrina', 'Leticia', 'Marites', 'Nenita', 'Rowena', 'Susana', 'Teresita', 'Vilma'];

    private const LAST_NAMES = ['Abad', 'Aquino', 'Bautista', 'Cabrera', 'Castillo', 'Domingo', 'Enriquez', 'Fernandez', 'Garcia', 'Hernandez', 'Ignacio', 'Lacson', 'Mendoza', 'Navarro', 'Ocampo', 'Pascual', 'Ramos', 'Salazar', 'Torres', 'Valdez'];

    private const BARANGAYS_PER_MUNICIPALITY = [
        'Pagadian City' => 6,
        'Molave' => 3,
        'Aurora' => 3,
        'Dumingag' => 2,
        'Labangan' => 2,
        'Tukuran' => 2,
    ];

    private int $count = 0;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demonstration data must never be added in production.');
        }

        if (Person::query()->withTrashed()->exists()) {
            return;
        }

        mt_srand(2026);

        DB::transaction(function (): void {
            foreach (self::BARANGAYS_PER_MUNICIPALITY as $name => $barangayCount) {
                $barangays = Barangay::query()
                    ->whereBelongsTo(Municipality::query()->where('name', $name)->firstOrFail())
                    ->orderBy('name')
                    ->limit($barangayCount)
                    ->get();

                foreach ($barangays as $barangay) {
                    $this->household($barangay);
                    $this->household($barangay);
                    $this->person($barangay, $this->pick(self::LAST_NAMES), $this->randomSex(), mt_rand(18, 65), mt_rand(1, 5));
                }
            }
        });
    }

    private function household(Barangay $barangay): void
    {
        $lastName = $this->pick(self::LAST_NAMES);
        $purok = mt_rand(1, 5);
        $age = mt_rand(42, 62);
        $household = Household::query()->create();

        $father = $this->person($barangay, $lastName, Sex::Male, $age, $purok, ['household_id' => $household->id]);
        $mother = $this->person($barangay, $lastName, Sex::Female, $age - mt_rand(1, 4), $purok, ['household_id' => $household->id]);
        $father->forceFill(['spouse_id' => $mother->id])->save();
        $mother->forceFill(['spouse_id' => $father->id])->save();

        foreach (range(1, mt_rand(1, 3)) as $position) {
            $this->person($barangay, $lastName, $this->randomSex(), max(8, $age - 20 - $position * 4), $purok, [
                'household_id' => $household->id,
                'father_id' => $father->id,
                'mother_id' => $mother->id,
            ]);
        }
    }

    /**
     * @param  array<string, int>  $family
     */
    private function person(Barangay $barangay, string $lastName, Sex $sex, int $age, int $purok, array $family = []): Person
    {
        $this->count++;
        $isVoter = $age >= Person::VOTING_AGE;

        $person = new Person([
            'first_name' => $this->pick($sex === Sex::Male ? self::MALE_NAMES : self::FEMALE_NAMES),
            'last_name' => $lastName,
            'sex' => $sex,
            'recorded_age' => $age,
            'contact_number' => $isVoter ? sprintf('09XX XXX %04d', $this->count) : null,
            'barangay_id' => $barangay->id,
            'purok' => $purok,
            'income_level' => mt_rand(0, 2),
            'education' => mt_rand(1, 3),
            'government_program' => mt_rand(0, 9) < 7 ? 0 : mt_rand(1, 4),
            'uses_social_media' => mt_rand(0, 1) === 1,
            'affiliation' => $isVoter ? Affiliation::from(mt_rand(0, 4)) : null,
            'visited_at' => $isVoter && mt_rand(0, 2) > 0 ? now() : null,
            'consented_at' => now(),
        ]);
        $person->forceFill($family)->save();

        return $person;
    }

    private function randomSex(): Sex
    {
        return mt_rand(0, 1) === 1 ? Sex::Male : Sex::Female;
    }

    /**
     * @param  list<string>  $values
     */
    private function pick(array $values): string
    {
        return $values[mt_rand(0, count($values) - 1)];
    }
}
