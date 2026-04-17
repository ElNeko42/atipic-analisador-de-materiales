<?php

namespace Database\Seeders;

use App\Models\Provider;
use App\Models\Material;
use Illuminate\Database\Seeder;

class DataSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Create a set of base materials
        Material::factory()->count(100)->create();

        // 2. Create providers
        Provider::factory()->count(20)->create();
    }
}
