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

class ProcessImportSessionFile implements ShouldQueue, ShouldBeUnique
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const ALLOWED_MIMES = [
        'pdf'  => ['application/pdf'],
        'xls'  => ['application/vnd.ms-excel', 'application/x-cfb', 'application/CDFV2'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'xlsm' => ['application/vnd.ms-excel.sheet.macroenabled.12', 'application/vnd.ms-excel', 'application/zip'],
        'csv'  => ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'],
    ];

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
            'status'                => 'processing',
            'attempt'               => $this->attempts(),
            'max_attempts'          => $this->tries,
            'error'                 => null,
            'binary_fetch_attempts' => 0,
        ]);

        $absoluteTempPath = Storage::disk('local')->path($this->tempStoragePath);

        try {
            $this->validateRealMimeType($absoluteTempPath, $this->importSessionFile->file_name);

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

            $fileBinaryUrl = URL::temporarySignedRoute(
                'imports.files.binary',
                now()->addHours(2),
                ['importSessionFile' => $this->importSessionFile->id]
            );

            $sessionData = $this->importSessionFile->importSession;

            Log::channel('jobs')->info('[ProcessImportSessionFile] POSTing to n8n', [
                'file_id'       => $this->importSessionFile->id,
                'webhook'       => $this->webhookUrl,
                'callbackUrl'   => $callbackUrl,
                'fileBinaryUrl' => $fileBinaryUrl,
            ]);

            $response = Http::timeout(20)
                ->connectTimeout(10)
                ->when(app()->environment('local'), fn($http) => $http->withoutVerifying())
                ->attach('file', file_get_contents($absoluteTempPath), $this->importSessionFile->file_name)
                ->post($this->webhookUrl, [
                    'sessionId'           => $sessionData->session_id,
                    'importSessionId'     => $this->importSessionFile->import_session_id,
                    'importSessionFileId' => $this->importSessionFile->id,
                    'callbackUrl'         => $callbackUrl,
                    'fileBinaryUrl'       => $fileBinaryUrl,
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
        }
    }

    private function validateRealMimeType(string $absolutePath, string $fileName): void
    {
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (!isset(self::ALLOWED_MIMES[$extension])) {
            throw new Exception("Extensión no permitida: .{$extension}");
        }

        $detectedMime = mime_content_type($absolutePath);

        if ($detectedMime === false) {
            throw new Exception("No se pudo detectar el tipo MIME del archivo {$fileName}");
        }

        if (!in_array($detectedMime, self::ALLOWED_MIMES[$extension], true)) {
            throw new Exception(
                "El contenido del archivo no coincide con su extensión .{$extension} (detectado: {$detectedMime})"
            );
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
