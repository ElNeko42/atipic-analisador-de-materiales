<?php

namespace Database\Seeders;

use App\Models\ImportSession;
use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ImportSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::first();

        if (!$user) {
            $user = User::factory()->create([
                'name' => 'admin',
                'email' => 'admin@vilatec.com',
                'password' => bcrypt('@1VilaTec'),
            ]);
        }

        // --- SESSION 1: Importación de Proveedores Textiles ---
        $sid1 = 'imp_7a28b03fde8f734687e63fe7b95932b1';
        ImportSession::create([
            'user_id' => $user->id,
            'session_id' => $sid1,
            'title' => 'Proveedores Textiles 2024',
        ]);

        $messages1 = [
            [
                'session_id' => $sid1,
                'message' => ['content' => "He subido el catálogo de proveedores de algodón.", 'type' => 'human'],
                'created_at' => '2026-03-01 10:00:00',
            ],
            [
                'session_id' => $sid1,
                'message' => ['content' => "{\"output\":{\"output\":\"He recibido el archivo. He detectado 5 proveedores nuevos y 12 materiales. He notado que el proveedor 'EcoCotton' no tiene NIF en el documento. ¿Deseas que lo busque en la base de datos o prefieres introducirlo manualmente?\",\"metadata\":{}}}", 'type' => 'ai'],
                'created_at' => '2026-03-01 10:00:05',
            ],
            [
                'session_id' => $sid1,
                'message' => ['content' => "Búscalo en la base de datos por favor.", 'type' => 'human'],
                'created_at' => '2026-03-01 10:05:00',
            ],
            [
                'session_id' => $sid1,
                'message' => ['content' => "{\"output\":{\"output\":\"Localizado. El NIF de 'EcoCotton' es B12345678. He procedido a vincularlo. Los materiales se han mapeado correctamente. ¿Quieres revisar la lista antes de finalizar la importación?\",\"metadata\":{}}}", 'type' => 'ai'],
                'created_at' => '2026-03-01 10:05:10',
            ],
        ];

        foreach ($messages1 as $m) ChatMessage::create($m);

        // --- SESSION 2: Tarifas Construcción ---
        $sid2 = 'imp_2f7af6e2171d5c6a0e3c3e24658b3c32';
        ImportSession::create([
            'user_id' => $user->id,
            'session_id' => $sid2,
            'title' => 'Tarifas Aceros S.A.',
        ]);

        ChatMessage::create([
            'session_id' => $sid2,
            'message' => ['content' => "Analiza este PDF con los precios de este mes.", 'type' => 'human'],
            'created_at' => '2026-03-05 14:20:00',
        ]);

        ChatMessage::create([
            'session_id' => $sid2,
            'message' => ['content' => "{\"output\":{\"output\":\"Analizando PDF... Veo que hay un incremento del 5% en las vigas de acero respecto al mes anterior. ¿Quieres que actualice los precios automáticamente o generamos una comparativa primero?\",\"metadata\":{}}}", 'type' => 'ai'],
            'created_at' => '2026-03-05 14:20:15',
        ]);

        // --- SESSION 3: Importación Errónea (Pendiente) ---
        $sid3 = 'imp_10ff00494494a20f6c66bfea1aaf2874';
        ImportSession::create([
            'user_id' => $user->id,
            'session_id' => $sid3,
            'title' => 'Importación incompleta',
        ]);

        ChatMessage::create([
            'session_id' => $sid3,
            'message' => ['content' => "Hola, intenta procesar este excel.", 'type' => 'human'],
            'created_at' => '2026-03-09 09:00:00',
        ]);

        ChatMessage::create([
            'session_id' => $sid3,
            'message' => ['content' => "{\"output\":{\"output\":\"El archivo parece tener un formato de columnas no reconocido para la sección de 'Cantidades'. Por favor, indícame qué columna corresponde a la cantidad en stock.\",\"metadata\":{}}}", 'type' => 'ai'],
            'created_at' => '2026-03-09 09:00:30',
        ]);
    }
}
