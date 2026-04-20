<?php

namespace App\Services;

use App\Models\ImportSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ImportSessionFinalizer
{

    public static function maybeFinalizeSession(int $importSessionId): void
    {
        $session = ImportSession::with('files')->find($importSessionId);
        if (!$session) {
            return;
        }

        if (in_array($session->status, ['completed', 'completed_with_errors', 'error', 'cancelled'])) {
            return;
        }

        $counts = DB::table('import_session_files')
            ->selectRaw("
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed,
                SUM(CASE WHEN status = 'error' THEN 1 ELSE 0 END) AS errored,
                SUM(CASE WHEN status IN ('pending','processing') THEN 1 ELSE 0 END) AS pending
            ")
            ->where('import_session_id', $importSessionId)
            ->first();

        if (!$counts || (int) $counts->pending > 0) {
            return; // todavía hay archivos en vuelo
        }

        $total     = (int) $counts->total;
        $errored   = (int) $counts->errored;
        $completed = (int) $counts->completed;

        $status = match (true) {
            $errored === $total           => 'error',
            $errored > 0 && $completed > 0 => 'completed_with_errors',
            default                        => 'completed',
        };

        $session->update(['status' => $status]);

        // Limpieza del tempDir (ya no lo necesitamos)
        $tempDir = "import_temp/{$session->session_id}";
        if (Storage::disk('local')->exists($tempDir)) {
            try {
                Storage::disk('local')->deleteDirectory($tempDir);
            } catch (\Throwable) {
                // non-fatal
            }
        }
    }
}
