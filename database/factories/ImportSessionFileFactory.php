<?php

namespace Database\Factories;

use App\Models\ImportSession;
use App\Models\ImportSessionFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ImportSessionFile>
 */
class ImportSessionFileFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = ImportSessionFile::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $extension = $this->faker->randomElement(['xlsx', 'pdf']);
        $fileName = $this->faker->words(2, true) . '.' . $extension;
        $fileName = str_replace(' ', '_', $fileName);
        $status = $this->faker->randomElement(['pending', 'processing', 'completed', 'error']);

        // Generar un número aleatorio de materiales (ej. entre 1 y 5)
        $materialsCount = $this->faker->numberBetween(1, 5);
        $materials = [];
        $withCatalogMatch = 0;

        for ($i = 0; $i < $materialsCount; $i++) {
            $hasMatch = $this->faker->boolean(20); // 20% de probabilidad de tener coincidencia
            if ($hasMatch) {
                $withCatalogMatch++;
            }

            $materials[] = [
                'index' => $i,
                'reference' => strtoupper($this->faker->bothify('D####?????')),
                'name' => strtoupper($this->faker->words(3, true)),
                'model' => strtoupper($this->faker->words(2, true)),
                'provider_description' => strtoupper($this->faker->sentence(6)),
                'material_description' => $this->faker->sentence(10),
                'color' => $this->faker->safeColorName(),
                'dimensions' => $this->faker->numberBetween(2, 10) . 'mm ' . $this->faker->numberBetween(1000, 3050) . 'x' . $this->faker->numberBetween(1000, 2050) . 'mm',
                'keyword' => implode(', ', $this->faker->words(3)),
                'price' => $this->faker->randomFloat(2, 10, 500),
                'unit' => $this->faker->randomElement(['ud', 'm2', 'ml']),
                'quantity' => $this->faker->numberBetween(1, 50),
                'discount' => $this->faker->randomElement([0, 0, 0, 5, 10, 15]), // Más probabilidad de 0
                'has_match' => $hasMatch,
                'catalog_matches' => $hasMatch ? [
                    ['id' => $this->faker->randomNumber(4), 'name' => $this->faker->words(3, true), 'similarity' => $this->faker->randomFloat(2, 80, 100)]
                ] : [],
                'proposed_name' => ucfirst($this->faker->words(4, true)),
                'keywords' => $this->faker->words(5),
            ];
        }

        $withoutCatalogMatch = $materialsCount - $withCatalogMatch;
        $matchPercentage = $materialsCount > 0 ? round(($withCatalogMatch / $materialsCount) * 100, 2) : 0;

        return [
            'import_session_id' => ImportSession::factory(),
            'index' => function (array $attributes) {
                $maxIndex = ImportSessionFile::where('import_session_id', $attributes['import_session_id'])->max('index');
                return $maxIndex !== null ? $maxIndex + 1 : 0;
            },
            'file_name' => $fileName,
            'file_path' => function (array $attributes) use ($fileName) {
                $session = ImportSession::find($attributes['import_session_id']);
                return "/imports/{$session->session_id}/{$fileName}";
            },
            'provider' => [
                'name' => strtoupper($this->faker->company()),
                'nif' => $this->faker->vat(false), // Opcionalmente puedes usar 'vat' si tienes faker localizado en España, o 'bothify("A########")'
                'address' => strtoupper($this->faker->address()),
                'phone' => $this->faker->phoneNumber(),
                'email' => $this->faker->optional(0.7)->companyEmail(), // 70% de probabilidad de tener email
                'website' => $this->faker->optional(0.5)->domainName(),
                'contact' => strtoupper($this->faker->name()),
            ],
            'materials' => $materials,
            'summary' => [
                'total_materials' => $materialsCount,
                'with_catalog_match' => $withCatalogMatch,
                'without_catalog_match' => $withoutCatalogMatch,
                'match_percentage' => $matchPercentage,
            ],
            'status' => $status,
            'created_at' => now()->subMinutes($this->faker->numberBetween(10, 60)),
            'updated_at' => now()->subMinutes($this->faker->numberBetween(0, 9)),
            'analyzed_at' => function (array $attributes) {
                return $attributes['status'] === 'completed' ? now()->subMinutes($this->faker->numberBetween(0, 9)) : null;
            },
        ];
    }
}
