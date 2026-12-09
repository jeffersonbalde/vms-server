<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Starting values only: whatever was changed in Settings is kept.
 */
class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        Setting::query()->firstOrCreate(['key' => 'groups'], ['value' => [
            ['name' => 'Red', 'color' => '#d92d20'],
            ['name' => 'Orange', 'color' => '#f97316'],
        ]]);

        Setting::query()->firstOrCreate(['key' => 'neutral'], ['value' => [
            'name' => 'Neutral',
            'color' => '#b6bfcc',
        ]]);
    }
}
