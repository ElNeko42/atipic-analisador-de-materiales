<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ImportCallbackController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\ImportFileController;
use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

Route::post('/imports/callback/{importSessionFile}', ImportCallbackController::class)
    ->middleware('signed')
    ->name('imports.callback');

Route::get('/imports/files/{importSessionFile}/binary', ImportFileController::class)
    ->middleware('signed')
    ->name('imports.files.binary');

Route::middleware('auth')->group(function () {
    Route::get('/', function () {
        return redirect()->route('chat');
    });
    Route::get('/chat', [ChatController::class, 'index'])->name('chat');
    Route::get('/chat/{sessionId}', [ChatController::class, 'index'])->name('chat.show');
    Route::post('/chat/send', [ChatController::class, 'send'])->name('chat.send');
    Route::patch('/chat/{sessionId}', [ChatController::class, 'update'])->name('chat.update');
    Route::post('/chat/{sessionId}/pin', [ChatController::class, 'pin'])->name('chat.pin');
    Route::delete('/chat/{sessionId}', [ChatController::class, 'destroy'])->name('chat.destroy');

    Route::resource('providers', ProviderController::class);
    Route::get('/providers/{provider}/materials', [ProviderController::class, 'materials'])->name('providers.materials');
    Route::patch('/providers/{provider}/materials/{providerMaterial}', [ProviderController::class, 'updateMaterial'])->name('providers.materials.update');
    Route::delete('/providers/{provider}/materials/{providerMaterial}', [ProviderController::class, 'destroyMaterial'])->name('providers.materials.destroy');
    Route::get('/providers/{provider}/files/{providerFile}', [ProviderController::class, 'serveFile'])->name('providers.files.serve');
    Route::resource('materials', MaterialController::class);

    Route::get('/import', [ImportController::class, 'index'])->name('import');
    Route::get('/import/search-materials', [ImportController::class, 'searchMaterials'])->name('import.search-materials');
    Route::get('/import/search-providers', [ImportController::class, 'searchProviders'])->name('import.search-providers');
    Route::post('/import/process', [ImportController::class, 'process'])->name('import.process');
    Route::post('/import/message', [ImportController::class, 'processMessage'])->name('import.message');
    Route::get('/import/{sessionId}/progress', [ImportController::class, 'progress'])->name('import.progress');
    Route::get('/import/{sessionId}/file/{fileIndex}', [ImportController::class, 'previewFile'])->name('import.preview-file');
    Route::delete('/import/{sessionId}/file/{fileIndex}', [ImportController::class, 'removeFile'])->name('import.remove-file');
    Route::post('/import/{sessionId}/reanalyze/{fileIndex}', [ImportController::class, 'reanalyzeFile'])->name('import.reanalyze');
    Route::patch('/import/{sessionId}/draft', [ImportController::class, 'saveDraft'])->name('import.draft');
    Route::post('/import/{sessionId}/save', [ImportController::class, 'save'])->name('import.save');
    Route::delete('/import/{sessionId}', [ImportController::class, 'destroy'])->name('import.destroy');
    Route::get('/import/{sessionId}', [ImportController::class, 'index'])->name('import.show');
    Route::get('/import/{sessionId}/save-status', [ImportController::class, 'saveStatus'])->name('import.save-status');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/credits/status', fn() => response()->json([
        'used'       => \App\Models\ChatTokenUsage::getUsedCredits(),
        'available'  => \App\Models\ChatTokenUsage::getAvailableCredits(),
        'total'      => \App\Models\ChatTokenUsage::TOTAL_CREDITS,
        'percentage' => round((\App\Models\ChatTokenUsage::getUsedCredits() / \App\Models\ChatTokenUsage::TOTAL_CREDITS) * 100, 2),
    ]))->middleware('auth')->name('credits.status');

    // ============================================================
    // TODO: TEMP — Ruta Reset DB — BORRAR ANTES DE PRODUCCIÓN
    // Borra TODOS los datos de la BBDD para pruebas en desarrollo.
    // Eliminar esta ruta y el botón en TopBar.vue cuando ya no sea necesario.
    // ============================================================
    Route::delete('/dev/reset-all', function () {
        \Illuminate\Support\Facades\DB::statement('
            TRUNCATE TABLE
                provider_materials,
                provider_files,
                providers,
                materials,
                chat_messages,
                chat_sessions,
                chat_tokens_usage,
                import_session_files,
                import_sessions
            RESTART IDENTITY CASCADE
        ');

        return response()->json(['ok' => true]);
    })->name('dev.reset-all');
    // ============================================================
    // FIN bloque TEMP Reset DB
    // ============================================================
});

require __DIR__ . '/auth.php';
