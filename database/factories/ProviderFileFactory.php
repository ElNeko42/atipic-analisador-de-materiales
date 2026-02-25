<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ProviderFile>
 */
class ProviderFileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $extension = $this->faker->randomElement(['xlsx', 'pdf', 'docx', 'doc', 'xls']);

        return [
            'filename' => $this->faker->word() . '.' . $extension,
            'date' => $this->faker->date(),
            'uploaded_at' => $this->faker->dateTimeBetween('-1 month', 'now'),
        ];
    }
}
