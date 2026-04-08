<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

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
    Route::resource('materials', MaterialController::class);

    Route::get('/import', [ImportController::class, 'index'])->name('import');
    Route::get('/import/search-materials', [ImportController::class, 'searchMaterials'])->name('import.search-materials');
    Route::get('/import/search-providers', [ImportController::class, 'searchProviders'])->name('import.search-providers');
    Route::post('/import/process', [ImportController::class, 'process'])->name('import.process');
    Route::post('/import/message', [ImportController::class, 'processMessage'])->name('import.message');
    Route::get('/import/{sessionId}/progress', [ImportController::class, 'progress'])->name('import.progress');
    Route::get('/import/{sessionId}/file/{fileIndex}', [ImportController::class, 'previewFile'])->name('import.preview-file');
    Route::post('/import/{sessionId}/save', [ImportController::class, 'save'])->name('import.save');
    Route::delete('/import/{sessionId}', [ImportController::class, 'destroy'])->name('import.destroy');
    Route::get('/import/{sessionId}', [ImportController::class, 'index'])->name('import.show');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/credits/status', fn() => response()->json([
    'used'       => \App\Models\ChatTokenUsage::getUsedCredits(),
    'available'  => \App\Models\ChatTokenUsage::getAvailableCredits(),
    'total'      => \App\Models\ChatTokenUsage::TOTAL_CREDITS,
    'percentage' => round((\App\Models\ChatTokenUsage::getUsedCredits() / \App\Models\ChatTokenUsage::TOTAL_CREDITS) * 100, 2),
]))->middleware('auth')->name('credits.status');
});

require __DIR__ . '/auth.php';
