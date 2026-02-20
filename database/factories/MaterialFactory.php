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
            'reference' => $this->faker->unique()->bothify('REF-?????-####'),
            'dimensions' => $this->faker->numberBetween(10, 100) . 'x' . $this->faker->numberBetween(10, 100) . 'cm',
            'unit' => $this->faker->randomElement(['m2', 'kg', 'ud', 'm']),
            'description' => $this->faker->sentence(),
            'tags' => [$this->faker->word(), $this->faker->word()],
        ];
    }
}
