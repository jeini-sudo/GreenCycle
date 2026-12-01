<?php

namespace Database\Seeders;

use App\Models\Seed;
use Illuminate\Database\Seeder;

class SeedSeeder extends Seeder
{
    public function run(): void
    {
        Seed::updateOrCreate(
            ['seed_name' => 'Semilla básica'],
            [
                'is_special' => false,
                'cares_per_level' => 5,
                'harvest_reward' => 10,
            ]
        );

        Seed::updateOrCreate(
            ['seed_name' => 'Semilla especial'],
            [
                'is_special' => true,
                'cares_per_level' => 3,
                'harvest_reward' => 7,
            ]
        );
    }
}
