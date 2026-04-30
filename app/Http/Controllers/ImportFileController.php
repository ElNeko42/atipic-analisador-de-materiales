<?php

namespace App\Http\Controllers;

use App\Models\ImportSessionFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImportFileController extends Controller
{
    private const MAX_ATTEMPTS = 3;

    public function __invoke(ImportSessionFile $importSessionFile): BinaryFileResponse
    {
        if ($importSessionFile->binary_fetch_attempts >= self::MAX_ATTEMPTS) {
            Log::warning('[ImportFileController] Max binary fetch attempts reached', [
                'file_id'  => $importSessionFile->id,
                'attempts' => $importSessionFile->binary_fetch_attempts,
            ]);
            abort(429, 'Maximum binary fetch attempts reached for this file');
        }

        abort_if(empty($importSessionFile->file_path), 404, 'File path not set');
        abort_unless(
            Storage::disk('private')->exists($importSessionFile->file_path),
            404,
            'File not found in private storage'
        );

        $importSessionFile->increment('binary_fetch_attempts');

        Log::info('[ImportFileController] Serving binary', [
            'file_id'  => $importSessionFile->id,
            'attempt'  => $importSessionFile->binary_fetch_attempts,
        ]);

        return response()->download(
            Storage::disk('private')->path($importSessionFile->file_path),
            $importSessionFile->file_name
        );
    }
}
