<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Material>
 */
class MaterialFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->words(3, true),
            'model' => $this->faker->bothify('Mod-####'),
            'description' => $this->faker->sentence(),
            'color' => $this->faker->optional(0.7)->safeColorName(),
            'dimensions' => $this->faker->optional(0.5)->numerify('##x## cm'),
            'unit' => $this->faker->randomElement(['m2', 'kg', 'ud', 'm', 'cm', 'mm']),
            'tags' => [$this->faker->word(), $this->faker->word()],
        ];
    }
}
