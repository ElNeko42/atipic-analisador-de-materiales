<?php

namespace App\Jobs;

use App\Models\ImportSession;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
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

        $metadata         = $importSession->metadata ?? [];
        $existingFiles    = $metadata['import_files'] ?? [];
        $existingByName   = collect($existingFiles)->keyBy('file_name');
        $maxExistingIndex = collect($existingFiles)->max('index') ?? 0;

        $newFileEntries = collect($fileNames)->map(function ($name, $i) use ($existingByName, $maxExistingIndex) {
            if ($existingByName->has($name)) {
                $entry           = $existingByName[$name];
                $entry['status'] = 'pending';
                unset($entry['error'], $entry['attempt'], $entry['max_attempts']);
                return $entry;
            }
            return [
                'index'     => $maxExistingIndex + $i + 1,
                'file_name' => $name,
                'status'    => 'pending',
            ];
        })->values()->toArray();

        $mergedFiles = collect($existingFiles)
            ->keyBy('file_name')
            ->merge(collect($newFileEntries)->keyBy('file_name'))
            ->values()
            ->sortBy('index')
            ->values()
            ->toArray();

        $metadata['status']       = 'processing';
        $metadata['total_files']  = count($mergedFiles);
        $metadata['import_files'] = $mergedFiles;

        $importSession->update(['metadata' => $metadata]);

        $mergedByName = collect($mergedFiles)->keyBy('file_name');

        $jobs = [];
        foreach ($fileNames as $fileName) {
            $fileIndex = $mergedByName[$fileName]['index'];
            $jobs[] = new ProcessSingleImport(
                importSessionId: $importSession->id,
                sessionId:       $importSession->session_id,
                webhookUrl:      $webhookUrl,
                tempDir:         $tempDir,
                fileName:        $fileName,
                fileIndex:       $fileIndex,
                userId:          $importSession->user_id,
            );
        }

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

                $metadata = $importSession->metadata ?? [];
                $metadata['status'] = $status;
                unset($metadata['batch_id']);

                $importSession->update([
                    'metadata'     => $metadata,
                    'completed_at' => now(),
                    'title'        => self::buildTitle($metadata),
                ]);

                self::cleanupTempDir($tempDir, $importSession->session_id);
            })
            ->dispatch();

        $metadata = $importSession->metadata ?? [];
        $metadata['batch_id'] = $batch->id;
        $importSession->update(['metadata' => $metadata]);

        return $batch;
    }

    private static function buildTitle(array $metadata): string
    {
        $files     = $metadata['import_files'] ?? [];
        $providers = collect($files)
            ->pluck('provider_name')
            ->filter()
            ->unique()
            ->values();

        if ($providers->isEmpty()) {
            $total = count($files);
            return "{$total} " . ($total === 1 ? 'document' : 'documents');
        }

        if ($providers->count() <= 3) {
            return $providers->join(', ');
        }

        $remaining = $providers->count() - 2;
        return $providers->take(2)->join(', ') . " (+{$remaining})";
    }

    private static function cleanupTempDir(string $tempDir, string $sessionId): void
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
