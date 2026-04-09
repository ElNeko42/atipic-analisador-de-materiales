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

        $mimeType = mime_content_type($absolutePath) ?: 'application/octet-stream';

        $response = Http::timeout(560)
            ->connectTimeout(30)
            ->when(app()->environment('local'), fn($http) => $http->withoutVerifying())
            ->post($this->webhookUrl, [
                'sessionId'       => $this->sessionId,
                'importSessionId' => $this->importSessionId,
                'userId'          => $this->userId,
                'fileName'        => $this->fileName,
                'mimeType'        => $mimeType,
                'data'            => base64_encode(file_get_contents($absolutePath)),
            ]);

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
