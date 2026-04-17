<?php

namespace App\Jobs;

use App\Models\ImportSessionFile;
use Exception;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use \Illuminate\Http\File;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\MimeTypes;
use Symfony\Component\Process\Process;

class ProcessImportSessionFile implements ShouldQueue, ShouldBeUnique
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private string $tempStoragePath;
    private string $finalStorageDir;

    public int $tries = 3;
    public int $timeout = 600;
    public int $backoff = 60;

    public function __construct(
        private ImportSessionFile $importSessionFile,
        private string $webhookUrl,
        private string $tempStorageDir
    ) {
        $this->tempStoragePath = $this->tempStorageDir . '/' . $this->importSessionFile->file_name;
        $this->finalStorageDir = "imports/{$this->importSessionFile->import_session_id}";
    }

    public function uniqueId()
    {
        return $this->importSessionFile->id;
    }

    public function handle(): void
    {
        if ($this->batch()?->cancelled() || in_array($this->importSessionFile->status, ['completed', 'processing']) || $this->importSessionFile->file_path !== null) {
            return;
        }

        if (!$this->importSessionFile) {
            Log::error('[ProcessImportFileJob] ImportSessionFile record not found', [
                'import_session_file_id' => $this->importSessionFile->id,
            ]);
            return;
        }

        if (!Storage::disk('local')->exists($this->tempStoragePath)) {
            $this->markAsError($this->importSessionFile, 'File not found in temporary storage');
            return;
        }

        $this->importSessionFile->update([
            'status' => 'processing',
            'attempt' => $this->attempts(),
            'max_attempts' => $this->tries,
            'error' => null,
        ]);

        $absoluteTempPath = Storage::disk('local')->path($this->tempStoragePath);
        $extension = strtolower(pathinfo($this->importSessionFile->file_name, PATHINFO_EXTENSION));

        $payloadAbsolutePath = $absoluteTempPath;
        $payloadFileName = $this->importSessionFile->file_name;
        $convertedTmpPath = null;

        // Convert Excel files to structured txt
        if (in_array($extension, ['xls', 'xlsx', 'xlsm'])) {
            try {
                $convertedTmpPath = $this->convertExcelToTxt($absoluteTempPath, $this->importSessionFile->file_name);
                $payloadAbsolutePath = $convertedTmpPath;
                $payloadFileName = pathinfo($this->importSessionFile->file_name, PATHINFO_FILENAME) . '.txt';
            } catch (Exception $e) {
                Log::error('[ProcessImportFileJob] Excel conversion failed', [
                    'file' => $this->importSessionFile->file_name,
                    'error' => $e->getMessage(),
                ]);
                $this->markAsError($this->importSessionFile, 'Excel conversion failed: ' . $e->getMessage());
                throw $e;
            }
        }

        try {
            $mimeType = $this->resolveMimeType($payloadAbsolutePath, $payloadFileName);
            $sessionData = $this->importSessionFile->importSession;

            // @TODO ESTE ES EL VERDADERO PROBLEMA DEL PROCESO QUE ESPERAMOS A QUE N8N ACABE PARA HACER ALGO HACEMOS UNA LLAMADA SINCRONA A N8N!!!

            $response = Http::timeout(560) // @TODO REVISAR ESTE TIEMPO QUE ES DEMASIADO ALTO
                ->connectTimeout(30)
                ->when(app()->environment('local'), fn($http) => $http->withoutVerifying())
                ->attach('file', file_get_contents($payloadAbsolutePath), $payloadFileName)
                ->post($this->webhookUrl, [
                    'sessionId' => $sessionData->session_id,
                    'importSessionId' => $this->importSessionFile->import_session_id,
                    'userId' => $sessionData->user_id,
                    'fileName' => $payloadFileName,
                    'originalFileName' => $this->importSessionFile->file_name,
                    'mimeType' => $mimeType,
                ]);
            // @TODO REVISAR ESTOS PARAMETROS QUE LE PASAMOS A N8N, CREO QEU HAY COSAS QUE NO ENTIENDO PORQUE SE LE PASAN (userId, fileName, originalFileName, mimeType)

            if ($response->failed()) {
                throw new Exception('Webhook error (HTTP ' . $response->status() . ')');
            }

            $responseData = $response->json();
            $result = $responseData[0] ?? $responseData;
            $filePath = $this->copyToPrivateStorage($this->tempStoragePath, $this->finalStorageDir);

            $this->importSessionFile->update([
                'file_path' => $filePath,
                'status' => 'completed',
                'attempt' => null,
                'max_attempts' => null,
                'error' => null,
                'provider' => $result['extracted_provider'] ?? null,
                'materials' => $result['materials'] ?? [],
                'summary' => $result['summary'] ?? null,
                'notes' => $result['notes'] ?? null,
                'analyzed_at' => now(),
            ]);

            $this->cleanupTempFile($this->tempStoragePath);
        } catch (Exception $e) {
            $this->markAsError($this->importSessionFile, $e->getMessage());
            throw $e;
        } finally {
            if ($convertedTmpPath && file_exists($convertedTmpPath)) {
                @unlink($convertedTmpPath);
            }
        }
    }

    private function markAsError(ImportSessionFile $fileRecord, string $errorMessage): void
    {
        $fileRecord->update([
            'status' => 'error',
            'attempt' => $this->attempts(),
            'max_attempts' => $this->tries,
            'error' => $errorMessage,
        ]);
    }

    private function convertExcelToTxt(string $absoluteSourcePath, string $originalFileName): string
    {
        $pythonExecutable = config('services.python_executable_path', 'python');
        $script = base_path('scripts/excel_to_rag.py');

        if (!file_exists($script)) {
            throw new Exception("Conversion script not found at: {$script}");
        }

        $baseName = pathinfo($originalFileName, PATHINFO_FILENAME);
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
            Log::warning('[ProcessImportFileJob] Error moving file to storage', [
                'file' => $this->importSessionFile->file_name,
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
            Log::warning('[ProcessImportFileJob] Error cleaning up temp file', [
                'file' => $this->importSessionFile->file_name,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function resolveMimeType(string $absolutePath, string $fileName): string
    {
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $mimeTypes = MimeTypes::getDefault();
        $types = $mimeTypes->getMimeTypes($extension);
        if (!empty($types)) {
            return $types[0];
        }

        return $mimeTypes->guessMimeType($absolutePath) ?? 'application/octet-stream';
    }

    public function failed(\Throwable $exception): void
    {
        if ($this->importSessionFile) {
            $this->markAsError($this->importSessionFile, $exception->getMessage());
        }
        $this->cleanupTempFile($this->tempStoragePath);
    }
}
