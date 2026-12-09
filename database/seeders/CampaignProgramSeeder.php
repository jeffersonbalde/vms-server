<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\CampaignProgram;
use App\Models\Person;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Invented campaign programs, with some of the voters of the place ticked as
 * joined, for trying out the screens. Every barangay that has voters gets a
 * few, spread over the months before and after today. Does nothing when
 * programs are already recorded, and refuses to run in production.
 */
class CampaignProgramSeeder extends Seeder
{
    private const NAMES = [
        'House-to-house, Purok 1 to 3',
        'Pulong-pulong with farmers',
        'Volunteer orientation',
        'Pulong-pulong, women sector',
        'Motorcade around the town',
        'Youth basketball games',
        'Municipal rally',
        'House-to-house, whole barangay',
        'Pulong-pulong with fisherfolk',
        'Pulong-pulong with vendors',
        'Senior citizens gathering',
        'Barangay coordinators meeting',
        'Medical mission',
        'Tree planting',
        'Community clean-up drive',
        'Livelihood seminar',
    ];

    /** How many programs each barangay gets. */
    private const PER_BARANGAY = 3;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demonstration data must never be added in production.');
        }

        if (CampaignProgram::query()->exists()) {
            return;
        }

        $barangays = Barangay::query()
            ->whereIn('id', Person::query()->voters()->select('barangay_id'))
            ->orderBy('id')
            ->get();

        mt_srand(2026);

        DB::transaction(function () use ($barangays): void {
            foreach ($barangays as $index => $barangay) {
                foreach (range(0, self::PER_BARANGAY - 1) as $round) {
                    // From about five months ago to two months ahead.
                    $days = -150 + (($index * 37 + $round * 61) % 210);

                    $program = CampaignProgram::query()->create([
                        'name' => self::NAMES[($index * self::PER_BARANGAY + $round) % count(self::NAMES)],
                        'held_on' => now()->addDays($days)->toDateString(),
                        'barangay_id' => $barangay->id,
                    ]);

                    // Programs still to come have nobody who joined yet.
                    if ($days <= 0) {
                        $this->tick($program);
                    }
                }
            }
        });
    }

    /**
     * About half to two thirds of the voters of the program's barangay.
     */
    private function tick(CampaignProgram $program): void
    {
        $voters = Person::query()->voters()->where('barangay_id', $program->barangay_id)->pluck('id');
        $share = mt_rand(5, 7);

        $program->people()->attach($voters->filter(fn (): bool => mt_rand(1, 10) <= $share)->all());
    }
}
