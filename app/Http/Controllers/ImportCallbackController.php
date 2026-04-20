<?php

namespace App\Http\Controllers;

use App\Models\ImportSessionFile;
use App\Services\ImportSessionFinalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ImportCallbackController extends Controller
{
    public function __invoke(Request $request, ImportSessionFile $importSessionFile): JsonResponse
    {
        if (in_array($importSessionFile->status, ['completed', 'error'])) {
            Log::info('[ImportCallback] Ignored callback for file already in final state', [
                'file_id' => $importSessionFile->id,
                'status'  => $importSessionFile->status,
            ]);
            return response()->json(['ok' => true, 'ignored' => true]);
        }

        $validated = $request->validate([
            'status'             => 'required|in:completed,error',
            'error'              => 'nullable|string|max:2000',
            'extracted_provider' => 'nullable|array',
            'materials'          => 'nullable|array',
            'summary'            => 'nullable|array',
            'notes'              => 'nullable|string',
        ]);

        if ($validated['status'] === 'error') {
            $importSessionFile->update([
                'status'      => 'error',
                'error'       => $validated['error'] ?? 'Unknown error from n8n',
                'analyzed_at' => now(),
            ]);
        } else {
            $importSessionFile->update([
                'status'       => 'completed',
                'attempt'      => null,
                'max_attempts' => null,
                'error'        => null,
                'provider'     => $validated['extracted_provider'] ?? null,
                'materials'    => $validated['materials'] ?? [],
                'summary'      => $validated['summary'] ?? null,
                'notes'        => $validated['notes'] ?? null,
                'analyzed_at'  => now(),
            ]);
        }

        ImportSessionFinalizer::maybeFinalizeSession($importSessionFile->import_session_id);

        return response()->json(['ok' => true]);
    }
}
