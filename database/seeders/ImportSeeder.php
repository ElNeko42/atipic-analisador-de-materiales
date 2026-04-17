<?php

namespace Database\Seeders;

use App\Models\ImportSession;
use App\Models\ImportSessionFile;
use App\Models\User;
use Illuminate\Database\Seeder;

class ImportSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::first();

        // --- SESSION 1: Importación de Proveedores Textiles ---
        $importSession1 = ImportSession::factory()->create([
            'user_id' => $user->id,
            'status' => 'completed',
        ]);
        for ($i = 0; $i < 5; $i++) {
            ImportSessionFile::factory()->create([
                'import_session_id' => $importSession1->id,
                'status' => 'completed'
            ]);
        }

        // --- SESSION 2: Importación de Proveedores Textiles ---
        $importSession2 = ImportSession::factory()->create([
            'user_id' => $user->id,
            'status' => 'completed',
        ]);
        for ($i = 0; $i < 2; $i++) {
            ImportSessionFile::factory()->create([
                'import_session_id' => $importSession2->id,
                'status' => 'completed'
            ]);
        }

        // --- SESSION 3: Importación de Proveedores Textiles ---
        $importSession3 = ImportSession::factory()->create([
            'user_id' => $user->id,
            'status' => 'processing',
        ]);
        for ($i = 0; $i < 2; $i++) {
            ImportSessionFile::factory()->create([
                'import_session_id' => $importSession3->id,
            ]);
        }
    }
}
