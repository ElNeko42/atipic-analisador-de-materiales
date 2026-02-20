<?php

namespace Database\Seeders;

use App\Models\Provider;
use App\Models\Material;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ProviderSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Create a set of base materials
        $materials = \App\Models\Material::factory()->count(100)->create();

        // 2. Create providers
        \App\Models\Provider::factory()->count(20)->create()->each(function ($provider) use ($materials) {
            // 3. For each provider, create between 0 and 5 files
            $fileCount = rand(0, 5);
            $files = collect();

            for ($i = 0; $i < $fileCount; $i++) {
                $files->push(\App\Models\ProviderFile::factory()->create([
                    'provider_id' => $provider->id,
                ]));
            }

            // 4. Create between 0 and 20 material relationships for this provider
            $materialCount = rand(0, 20);
            for ($i = 0; $i < $materialCount; $i++) {
                // Pick a random file if any exist, or null
                $file = $files->isNotEmpty() ? $files->random() : null;

                \App\Models\ProviderMaterial::factory()->create([
                    'provider_id' => $provider->id,
                    'material_id' => $materials->random()->id,
                    'provider_file_id' => $file ? $file->id : null,
                ]);
            }
        });
    }
}
