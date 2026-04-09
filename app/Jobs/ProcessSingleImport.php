<?php

namespace App\Jobs;

use App\Models\ImportSessionFile;
use Exception;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class ProcessSingleImport implements ShouldQueue, ShouldBeUnique
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 600;
    public int $backoff = 60;

    public function __construct(
        private int    $importSessionId,
        private int    $importSessionFileId,
        private string $sessionId,
        private string $webhookUrl,
        private string $tempDir,
        private string $fileName,
        private int    $userId,
    ) {}

    public function uniqueId(): string
    {
        return "import_file_{$this->importSessionFileId}";
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $file = ImportSessionFile::find($this->importSessionFileId);
        if (!$file) {
            Log::error('[ProcessSingleImport] ImportSessionFile not found', [
                'import_session_file_id' => $this->importSessionFileId,
            ]);
            return;
        }

        $storagePath = "imports/{$this->sessionId}/{$this->fileName}";
        if (Storage::disk('private')->exists($storagePath) && $file->status === 'completed') {
            Log::info('[ProcessSingleImport] File already processed, skipping', [
                'session_id'   => $this->sessionId,
                'storage_path' => $storagePath,
            ]);
            return;
        }

        $filePath     = $this->tempDir . '/' . $this->fileName;
        $absolutePath = Storage::disk('local')->path($filePath);

        if (!Storage::disk('local')->exists($filePath)) {
            Log::warning('[ProcessSingleImport] File not found in temp storage', [
                'session_id' => $this->sessionId,
                'file'       => $filePath,
                'attempt'    => $this->attempts(),
            ]);
            $file->update([
                'status'       => 'error',
                'attempt'      => $this->attempts(),
                'max_attempts' => $this->tries,
                'error'        => 'File not found in temporary storage',
            ]);
            return;
        }

        $file->update([
            'status'       => 'processing',
            'attempt'      => $this->attempts(),
            'max_attempts' => $this->tries,
            'error'        => null,
        ]);

        // Para Excel convertimos a TXT estructurado antes de mandarlo a n8n/Gemini.
        // PDF y CSV se envían tal cual.
        $extension = strtolower(pathinfo($this->fileName, PATHINFO_EXTENSION));
        $payloadAbsolutePath = $absolutePath;
        $payloadFileName     = $this->fileName;
        $convertedTmpPath    = null;

        if (in_array($extension, ['xls', 'xlsx', 'xlsm'])) {
            try {
                $convertedTmpPath = $this->convertExcelToTxt($absolutePath, $this->fileName);
                $payloadAbsolutePath = $convertedTmpPath;
                $payloadFileName     = pathinfo($this->fileName, PATHINFO_FILENAME) . '.txt';
            } catch (Exception $e) {
                Log::error('[ProcessSingleImport] Excel conversion failed', [
                    'session_id' => $this->sessionId,
                    'file'       => $this->fileName,
                    'error'      => $e->getMessage(),
                ]);
                $file->update([
                    'status'       => 'error',
                    'attempt'      => $this->attempts(),
                    'max_attempts' => $this->tries,
                    'error'        => 'Excel conversion failed: ' . $e->getMessage(),
                ]);
                throw $e;
            }
        }

        $mimeType = $this->resolveMimeType($payloadAbsolutePath, $payloadFileName);

        $response = Http::timeout(560)
            ->connectTimeout(30)
            ->when(app()->environment('local'), fn($http) => $http->withoutVerifying())
            ->post($this->webhookUrl, [
                'sessionId'         => $this->sessionId,
                'importSessionId'   => $this->importSessionId,
                'userId'            => $this->userId,
                'fileName'          => $payloadFileName,
                'originalFileName'  => $this->fileName,
                'mimeType'          => $mimeType,
                'data'              => base64_encode(file_get_contents($payloadAbsolutePath)),
            ]);

        if ($convertedTmpPath && file_exists($convertedTmpPath)) {
            @unlink($convertedTmpPath);
        }

        if (!$response || $response->failed()) {
            Log::error('[ProcessSingleImport] Error sending file to n8n', [
                'session_id' => $this->sessionId,
                'file'       => $this->fileName,
                'status'     => $response?->status(),
                'attempt'    => $this->attempts(),
            ]);

            $file->update([
                'status'       => 'error',
                'attempt'      => $this->attempts(),
                'max_attempts' => $this->tries,
                'error'        => 'Workflow error (HTTP ' . ($response?->status() ?? '?') . ')',
            ]);

            throw new Exception(
                "[ProcessSingleImport] HTTP error {$response?->status()} for {$this->fileName}"
            );
        }

        $responseData = $response->json();
        $result       = $responseData[0] ?? $responseData;

        $moved = $this->moveToStorage($this->tempDir . '/' . $this->fileName, $storagePath);

        $file->update([
            'status'       => 'completed',
            'attempt'      => null,
            'max_attempts' => null,
            'error'        => null,
            'provider'     => $result['extracted_provider'] ?? null,
            'materials'    => $result['materials'] ?? [],
            'summary'      => $result['summary'] ?? null,
            'notes'        => $result['notes'] ?? null,
            'analyzed_at'  => now(),
            'stored_path'  => $moved ? $storagePath : null,
        ]);

        $this->cleanupTempFile();
    }

    private function convertExcelToTxt(string $absoluteSourcePath, string $originalFileName): string
    {
        $pythonExecutable = config('services.python_executable_path', 'python');
        $script           = base_path('scripts/excel_to_rag.py');

        if (!file_exists($script)) {
            throw new Exception("Conversion script not found at: {$script}");
        }

        $baseName      = pathinfo($originalFileName, PATHINFO_FILENAME);
        $outputDir     = Storage::disk('local')->path('tmp');

        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0775, true);
        }

        $outputPath = $outputDir . DIRECTORY_SEPARATOR . $baseName . '_' . uniqid() . '.txt';

        $process = new Process([
            $pythonExecutable,
            $script,
            $absoluteSourcePath,
            $outputPath,
        ]);

        $process->setTimeout(300);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new Exception(
                'Python script error: ' . trim($process->getErrorOutput() ?: $process->getOutput())
            );
        }

        if (!file_exists($outputPath)) {
            throw new Exception("Converted file not found at: {$outputPath}");
        }

        return $outputPath;
    }

    private function moveToStorage(string $filePath, string $storagePath): bool
    {
        try {
            $contents = Storage::disk('local')->get($filePath);

            if ($contents === null) {
                return false;
            }

            Storage::disk('private')->put($storagePath, $contents);

            if (!Storage::disk('private')->exists($storagePath)) {
                return false;
            }

            Storage::disk('local')->delete($filePath);

            return true;
        } catch (Exception $e) {
            Log::warning('[ProcessSingleImport] Error moving file to storage', [
                'file'  => $this->fileName,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    private function cleanupTempFile(): void
    {
        $filePath = $this->tempDir . '/' . $this->fileName;
        try {
            if (Storage::disk('local')->exists($filePath)) {
                Storage::disk('local')->delete($filePath);
            }
        } catch (Exception $e) {
            Log::warning('[ProcessSingleImport] Error cleaning up temp file', [
                'file'  => $this->fileName,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function resolveMimeType(string $absolutePath, string $fileName): string
    {
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        $map = [
            'pdf'  => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'xls'  => 'application/vnd.ms-excel',
            'csv'  => 'text/csv',
            'txt'  => 'text/plain',
        ];

        if (isset($map[$extension])) {
            return $map[$extension];
        }

        return mime_content_type($absolutePath) ?: 'application/octet-stream';
    }

    public function failed(\Throwable $exception): void
    {
        $file = ImportSessionFile::find($this->importSessionFileId);
        if ($file) {
            $file->update([
                'status'       => 'error',
                'attempt'      => $this->tries,
                'max_attempts' => $this->tries,
                'error'        => $exception->getMessage(),
            ]);
        }

        $this->cleanupTempFile();
    }
}
