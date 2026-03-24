<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ProviderMaterial>
 */
class ProviderMaterialFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => $this->faker->bothify('PROV-REF-####'),
            'description' => $this->faker->sentence(),
            'quantity' => $this->faker->numberBetween(1, 100),
            'discount' => $this->faker->optional(0.2)->randomFloat(2, 0, 10),
            'price' => $this->faker->randomFloat(2, 10, 1000),
        ];
    }
}
