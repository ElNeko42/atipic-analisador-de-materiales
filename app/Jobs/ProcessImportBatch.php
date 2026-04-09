<?php

namespace App\Jobs;

use App\Models\ImportSession;
use App\Models\ImportSessionFile;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProcessImportBatch
{
    public static function dispatch(
        ImportSession $importSession,
        string        $webhookUrl,
        string        $tempDir,
        array         $fileNames,
    ): Batch {

        $jobs = DB::transaction(function () use ($importSession, $webhookUrl, $tempDir, $fileNames) {
            $maxIndex = (int) $importSession->files()->max('index');
            $jobs     = [];

            foreach ($fileNames as $fileName) {
                $file = ImportSessionFile::where('import_session_id', $importSession->id)
                    ->where('file_name', $fileName)
                    ->first();

                if ($file) {
                    // Release the ShouldBeUnique lock so the job can be re-queued.
                    // Key format: laravel_unique_job:{FullClass}{uniqueId}
                    Cache::forget('laravel_unique_job:' . ProcessSingleImport::class . "import_file_{$file->id}");

                    $file->update([
                        'status'       => 'pending',
                        'attempt'      => null,
                        'max_attempts' => null,
                        'error'        => null,
                    ]);
                } else {
                    $maxIndex++;
                    $file = ImportSessionFile::create([
                        'import_session_id' => $importSession->id,
                        'index'             => $maxIndex,
                        'file_name'         => $fileName,
                        'status'            => 'pending',
                    ]);
                }

                $jobs[] = new ProcessSingleImport(
                    importSessionId:     $importSession->id,
                    importSessionFileId: $file->id,
                    sessionId:           $importSession->session_id,
                    webhookUrl:          $webhookUrl,
                    tempDir:             $tempDir,
                    fileName:            $fileName,
                    userId:              $importSession->user_id,
                );
            }

            $metadata                = $importSession->metadata ?? [];
            $metadata['status']      = 'processing';
            $metadata['total_files'] = $importSession->files()->count();
            unset($metadata['import_files']);
            $importSession->update(['metadata' => $metadata]);

            return $jobs;
        });

        $batch = Bus::batch($jobs)
            ->name("import_batch_{$importSession->session_id}")
            ->allowFailures()
            ->onQueue('import-processing')
            ->catch(function (Batch $batch, \Throwable $e) use ($importSession) {
                Log::warning('[ProcessImportBatch] Job falló en batch', [
                    'session_id'  => $importSession->session_id,
                    'error'       => $e->getMessage(),
                    'failed_jobs' => $batch->failedJobs,
                ]);
            })
            ->finally(function (Batch $batch) use ($importSession, $tempDir) {
                $importSession->refresh();

                if ($batch->cancelled()) {
                    $status = 'cancelled';
                } elseif ($batch->failedJobs === $batch->totalJobs) {
                    $status = 'error';
                } elseif ($batch->failedJobs > 0) {
                    $status = 'completed_with_errors';
                } else {
                    $status = 'completed';
                }

                $metadata           = $importSession->metadata ?? [];
                $metadata['status'] = $status;
                unset($metadata['batch_id']);

                $importSession->update([
                    'metadata'     => $metadata,
                    'completed_at' => now(),
                    'title'        => ProcessImportBatch::buildTitle($importSession),
                ]);

                ProcessImportBatch::cleanupTempDir($tempDir, $importSession->session_id);
            })
            ->dispatch();

        $metadata             = $importSession->metadata ?? [];
        $metadata['batch_id'] = $batch->id;
        $importSession->update(['metadata' => $metadata]);

        return $batch;
    }

    public static function buildTitle(ImportSession $importSession): string
    {
        $providers = $importSession->files()
            ->whereNotNull('provider')
            ->get()
            ->map(fn($f) => $f->provider['name'] ?? null)
            ->filter()
            ->unique()
            ->values();

        if ($providers->isEmpty()) {
            $total = $importSession->files()->count();
            return "{$total} " . ($total === 1 ? 'document' : 'documents');
        }

        if ($providers->count() <= 3) {
            return $providers->join(', ');
        }

        $remaining = $providers->count() - 2;
        return $providers->take(2)->join(', ') . " (+{$remaining})";
    }

    public static function cleanupTempDir(string $tempDir, string $sessionId): void
    {
        try {
            if (!Storage::disk('local')->exists($tempDir)) {
                return;
            }

            $remaining = Storage::disk('local')->files($tempDir);
            if (empty($remaining)) {
                Storage::disk('local')->deleteDirectory($tempDir);
            }
        } catch (\Exception $e) {
            Log::warning('[ProcessImportBatch] Error cleaning up temp files', [
                'session_id' => $sessionId,
                'temp_dir'   => $tempDir,
                'error'      => $e->getMessage(),
            ]);
        }
    }
}
