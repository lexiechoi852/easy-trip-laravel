<?php

namespace Database\Seeders;

use App\Models\Attraction;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (Attraction::exists()) {
            return;
        }

        $this->call(AttractionSeeder::class);
        $this->call(OpeningHourSeeder::class);
    }
}
