<?php

namespace App\Jobs;

use App\Models\ImportSessionFile;
use Exception;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\File;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Process\Process;

class ProcessImportSessionFile implements ShouldQueue, ShouldBeUnique
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private string $tempStoragePath;
    private string $finalStorageDir;

    public int $tries = 3;
    public int $timeout = 120;
    public int $backoff = 30;

    public function __construct(
        private ImportSessionFile $importSessionFile,
        private string $webhookUrl,
        private string $tempStorageDir
    ) {
        $this->tempStoragePath = $this->tempStorageDir . '/' . $this->importSessionFile->file_name;
        $this->finalStorageDir = "imports/{$this->importSessionFile->import_session_id}";
    }

    public function uniqueId(): string
    {
        return (string) $this->importSessionFile->id;
    }

    public function handle(): void
    {
        Log::channel('jobs')->info('[ProcessImportSessionFile] Handling job', [
            'file_id'   => $this->importSessionFile->id,
            'status'    => $this->importSessionFile->status,
            'file_path' => $this->importSessionFile->file_path,
            'attempt'   => $this->attempts(),
        ]);

        if ($this->batch()?->cancelled()) {
            Log::channel('jobs')->info('[ProcessImportSessionFile] Batch cancelled, skipping', [
                'file_id' => $this->importSessionFile->id,
            ]);
            return;
        }

        if (in_array($this->importSessionFile->status, ['completed', 'error'])) {
            Log::channel('jobs')->info('[ProcessImportSessionFile] Already in final state, skipping', [
                'file_id' => $this->importSessionFile->id,
                'status'  => $this->importSessionFile->status,
            ]);
            return;
        }

        if (!Storage::disk('local')->exists($this->tempStoragePath)) {
            $this->markAsError('File not found in temporary storage');
            throw new Exception('File not found in temporary storage: ' . $this->tempStoragePath);
        }

        $this->importSessionFile->update([
            'status'       => 'processing',
            'attempt'      => $this->attempts(),
            'max_attempts' => $this->tries,
            'error'        => null,
        ]);

        $absoluteTempPath = Storage::disk('local')->path($this->tempStoragePath);
        $extension = strtolower(pathinfo($this->importSessionFile->file_name, PATHINFO_EXTENSION));

        $payloadAbsolutePath = $absoluteTempPath;
        $payloadFileName     = $this->importSessionFile->file_name;
        $convertedTmpPath    = null;

        if (in_array($extension, ['xls', 'xlsx', 'xlsm'])) {
            try {
                $convertedTmpPath    = $this->convertExcelToTxt($absoluteTempPath, $this->importSessionFile->file_name);
                $payloadAbsolutePath = $convertedTmpPath;
                $payloadFileName     = pathinfo($this->importSessionFile->file_name, PATHINFO_FILENAME) . '.txt';
            } catch (Exception $e) {
                Log::channel('jobs')->error('[ProcessImportSessionFile] Excel conversion failed', [
                    'file'  => $this->importSessionFile->file_name,
                    'error' => $e->getMessage(),
                ]);
                $this->markAsError('Excel conversion failed: ' . $e->getMessage());
                throw $e;
            }
        }

        try {
            $privatePath = $this->copyToPrivateStorage($this->tempStoragePath, $this->finalStorageDir);
            if ($privatePath === '') {
                throw new Exception('Failed to move file to private storage');
            }

            $this->importSessionFile->update(['file_path' => $privatePath]);

            $callbackUrl = URL::temporarySignedRoute(
                'imports.callback',
                now()->addHour(),
                ['importSessionFile' => $this->importSessionFile->id]
            );

            $sessionData = $this->importSessionFile->importSession;

            Log::channel('jobs')->info('[ProcessImportSessionFile] POSTing to n8n', [
                'file_id'     => $this->importSessionFile->id,
                'webhook'     => $this->webhookUrl,
                'callbackUrl' => $callbackUrl,
            ]);

            $response = Http::timeout(20)
                ->connectTimeout(10)
                ->when(app()->environment('local'), fn($http) => $http->withoutVerifying())
                ->attach('file', file_get_contents($payloadAbsolutePath), $payloadFileName)
                ->post($this->webhookUrl, [
                    'sessionId'           => $sessionData->session_id,
                    'importSessionId'     => $this->importSessionFile->import_session_id,
                    'importSessionFileId' => $this->importSessionFile->id,
                    'callbackUrl'         => $callbackUrl,
                ]);

            Log::channel('jobs')->info('[ProcessImportSessionFile] n8n response', [
                'file_id' => $this->importSessionFile->id,
                'status'  => $response->status(),
                'body'    => $response->body(),
            ]);

            if ($response->failed()) {
                throw new Exception('n8n webhook rejected the request (HTTP ' . $response->status() . ')');
            }

            $this->cleanupTempFile($this->tempStoragePath);
        } catch (Exception $e) {
            $this->markAsError($e->getMessage());
            throw $e;
        } finally {
            if ($convertedTmpPath && file_exists($convertedTmpPath)) {
                @unlink($convertedTmpPath);
            }
        }
    }

    private function markAsError(string $errorMessage): void
    {
        $this->importSessionFile->update([
            'status'       => 'error',
            'attempt'      => $this->attempts(),
            'max_attempts' => $this->tries,
            'error'        => $errorMessage,
        ]);
        Log::channel('jobs')->warning('[ProcessImportSessionFile] markAsError', [
            'file'  => $this->importSessionFile->file_name,
            'error' => $errorMessage,
        ]);
    }

    private function convertExcelToTxt(string $absoluteSourcePath, string $originalFileName): string
    {
        $pythonExecutable = config('services.python_executable_path', 'python');
        $script           = base_path('scripts/excel_to_rag.py');

        if (!file_exists($script)) {
            throw new Exception("Conversion script not found at: {$script}");
        }

        $baseName  = pathinfo($originalFileName, PATHINFO_FILENAME);
        $outputDir = Storage::disk('local')->path('tmp');
        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0775, true);
        }

        $outputPath = escapeshellarg($outputDir . DIRECTORY_SEPARATOR . $baseName . '_' . uniqid() . '.txt');
        $sourcePath = escapeshellarg($absoluteSourcePath);

        $process = Process::fromShellCommandline("{$pythonExecutable} {$script} {$sourcePath} {$outputPath}");
        $process->setTimeout(300);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new Exception('Python script error: ' . trim($process->getErrorOutput() ?: $process->getOutput()));
        }

        $cleanOutputPath = trim($outputPath, "'\"");
        if (!file_exists($cleanOutputPath)) {
            throw new Exception("Converted file not found at: {$cleanOutputPath}");
        }

        return $cleanOutputPath;
    }

    private function copyToPrivateStorage(string $tempPath, string $finalStorageDir): string
    {
        try {
            $absolutePath = Storage::disk('local')->path($tempPath);
            if (!file_exists($absolutePath)) {
                return '';
            }
            return Storage::disk('private')->putFile($finalStorageDir, new File($absolutePath));
        } catch (Exception $e) {
            Log::channel('jobs')->warning('[ProcessImportSessionFile] Error moving file to private storage', [
                'file'  => $this->importSessionFile->file_name,
                'error' => $e->getMessage(),
            ]);
        }
        return '';
    }

    private function cleanupTempFile(string $tempPath): void
    {
        try {
            if (Storage::disk('local')->exists($tempPath)) {
                Storage::disk('local')->delete($tempPath);
            }
        } catch (Exception $e) {
            Log::channel('jobs')->warning('[ProcessImportSessionFile] Error cleaning up temp file', [
                'file'  => $this->importSessionFile->file_name,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function failed(\Throwable $exception): void
    {
        if ($this->importSessionFile) {
            $this->markAsError($exception->getMessage());
        }
        $this->cleanupTempFile($this->tempStoragePath);
    }
}
