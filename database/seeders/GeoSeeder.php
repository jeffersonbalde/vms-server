<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\Municipality;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * The municipalities and barangays of Zamboanga del Sur. Safe to run again.
 */
class GeoSeeder extends Seeder
{
    public function run(): void
    {
        /** @var list<array{name: string, district: int, population: int|null, registered_voters: int|null, barangays: list<string>}> $places */
        $places = File::json(database_path('data/zamboanga-del-sur.json'));
        $now = now();

        DB::transaction(function () use ($places, $now): void {
            Municipality::query()->upsert(
                array_map(fn (array $place): array => [
                    'name' => $place['name'],
                    'district' => $place['district'],
                    'population' => $place['population'],
                    'registered_voters' => $place['registered_voters'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $places),
                ['name'],
                ['district', 'population', 'registered_voters', 'updated_at'],
            );

            $ids = Municipality::query()->pluck('id', 'name');

            $barangays = collect($places)->flatMap(fn (array $place): array => array_map(fn (string $name): array => [
                'municipality_id' => $ids[$place['name']],
                'name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ], $place['barangays']));

            foreach ($barangays->chunk(200) as $chunk) {
                Barangay::query()->upsert($chunk->values()->all(), ['municipality_id', 'name'], ['updated_at']);
            }
        });
    }
}
