<?php

namespace Database\Seeders;

use App\Models\GlobalVariable;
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

        GlobalVariable::insert([
            [
                'label' => 'versalian_init_chat_message',
                'value' => "¡Hola! Soy ValerIAn, tu asistente premium de Atipic. Mi función principal es optimizar tu cadena de suministro localizando los mejores precios y proveedores en nuestra base de datos. ¿En qué comparativa de productos puedo ayudarte hoy?",
            ],
            [
                'label' => 'tokens_start_date',
                'value' => "2026-03-22",
            ],
            [
                'label' => 'max_tokens',
                'value' => 10000,
            ],
        ]);

        $this->call([
            DataSeeder::class,
            ChatSeeder::class,
            ImportSeeder::class,
        ]);
    }
}
