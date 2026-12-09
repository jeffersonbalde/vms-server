<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database. Demonstration data and the default
     * administrator are created on a development computer only.
     */
    public function run(): void
    {
        $this->call([
            GeoSeeder::class,
            SettingsSeeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call([
                DemoSeeder::class,
                CampaignProgramSeeder::class,
                AdminUserSeeder::class,
            ]);
        }
    }
}
