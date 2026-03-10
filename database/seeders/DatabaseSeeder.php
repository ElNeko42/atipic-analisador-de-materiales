<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::factory()->create([
            'name' => 'admin',
            'email' => 'admin@vilatec.com',
            'password' => bcrypt('@1VilaTec'),
        ]);

        $this->call([
            DataSeeder::class,
            ChatSeeder::class,
            ImportSeeder::class,
        ]);
    }
}
