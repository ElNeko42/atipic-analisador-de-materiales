<?php

namespace App\Console\Commands;

use App\Models\ImportSessionFile;
use App\Services\ImportSessionFinalizer;
use Illuminate\Console\Command;

class DetectStuckImports extends Command
{
    protected $signature = 'imports:detect-stuck {--minutes=15 : Minutes without callback before marking as error}';
    protected $description = 'Mark import files stuck in processing (no callback received) as error';

    public function handle(): int
    {
        $threshold = now()->subMinutes((int) $this->option('minutes'));

        $stuck = ImportSessionFile::query()
            ->where('status', 'processing')
            ->where('updated_at', '<', $threshold)
            ->get();

        if ($stuck->isEmpty()) {
            $this->info('No stuck imports found.');
            return self::SUCCESS;
        }

        $affectedSessions = [];

        foreach ($stuck as $file) {
            $file->update([
                'status' => 'error',
                'error'  => 'Callback timeout: n8n did not respond within the expected time window',
            ]);
            $affectedSessions[$file->import_session_id] = true;

            $this->warn("Marked as stuck: file #{$file->id} (session #{$file->import_session_id})");
        }

        foreach (array_keys($affectedSessions) as $sessionId) {
            ImportSessionFinalizer::maybeFinalizeSession((int) $sessionId);
        }

        $this->info("Done. {$stuck->count()} files marked as error.");
        return self::SUCCESS;
    }
}
