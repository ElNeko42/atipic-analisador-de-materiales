<?php

namespace App\Jobs;

use App\Models\ImportSession;
use App\Models\Material;
use App\Models\Provider;
use App\Models\ProviderFile;
use App\Models\ProviderMaterial;
use Exception;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeUnique;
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
        private string $sessionId,
        private string $webhookUrl,
        private string $tempDir,
        private string $fileName,
        private int    $fileIndex,
        private int    $userId,
    ) {}

    public function uniqueId(): string
    {
        return "import_{$this->sessionId}_{$this->fileIndex}";
    }

    public function uniqueFor(): int
    {
        return 55;
    }

    public function handle(): void
    {
                if ($this->batch()?->cancelled()) {
            return;
        }

        $importSession = ImportSession::find($this->importSessionId);
        if (!$importSession) {
            Log::error('[ProcessSingleImport] ImportSession not found', [
                'import_session_id' => $this->importSessionId,
            ]);
            return;
        }

        $storagePath = "imports/{$this->sessionId}/{$this->fileName}";
        if (Storage::disk('private')->exists($storagePath)) {
            Log::info('[ProcessSingleImport] File already in private storage, skipping', [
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
            $this->updateFileEntry($importSession, [
                'status'       => 'error',
                'attempt'      => $this->attempts(),
                'max_attempts' => $this->tries,
                'error'        => 'File not found in temporary storage',
            ]);
            return;
        }

        $this->updateFileEntry($importSession, [
            'status'       => 'processing',
            'attempt'      => $this->attempts(),
            'max_attempts' => $this->tries,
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

            $this->updateFileEntry($importSession, [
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

        $extractedProvider = $result['extracted_provider'] ?? null;
        $existingProvider  = $result['existing_provider'] ?? null;
        $materials         = $result['materials'] ?? [];
        $summary           = $result['summary'] ?? [];
        $notes             = $result['notes'] ?? null;

        $moved = $this->moveToStorage($this->tempDir . '/' . $this->fileName, $storagePath);

        $this->updateFileEntry($importSession, [
            'status'              => 'completed',
            'attempt'             => null,
            'max_attempts'        => null,
            'provider_name'       => $extractedProvider['name'] ?? null,
            'total_materials'     => $summary['total_materials'] ?? count($materials),
            'matched_materials'   => $summary['with_catalog_match'] ?? 0,
            'unmatched_materials' => $summary['without_catalog_match'] ?? 0,
            'match_percentage'    => $summary['match_percentage'] ?? 0,
            'notes'               => $notes,
            'analyzed_at'         => now()->toISOString(),
            'n8n_result'          => $result,
            'stored_path'         => $moved ? $storagePath : null,
        ]);

        $this->cleanupTempFile();
    }

    private function persistToDatabase(?array $extractedProvider, ?array $existingProvider, array $materials): array
    {
        $providerId     = null;
        $providerFileId = null;

        try {
            if (!empty($existingProvider)) {
                $first      = is_array($existingProvider[0] ?? null) ? $existingProvider[0] : $existingProvider;
                $providerId = $first['id'] ?? null;
            }

            if (!$providerId && $extractedProvider) {
                $provider = Provider::create([
                    'name'    => $extractedProvider['name'] ?? 'Unknown provider',
                    'nif'     => $extractedProvider['nif'] ?? null,
                    'address' => $extractedProvider['address'] ?? null,
                    'phone'   => $extractedProvider['phone'] ?? null,
                    'email'   => $extractedProvider['email'] ?? null,
                    'website' => $extractedProvider['website'] ?? null,
                    'notes'   => $extractedProvider['contact'] ?? null,
                ]);
                $providerId = $provider->id;
            }

            if ($providerId) {
                $providerFile = ProviderFile::create([
                    'provider_id' => $providerId,
                    'filename'    => $this->fileName,
                    'date'        => now()->toDateString(),
                    'uploaded_at' => now(),
                ]);
                $providerFileId = $providerFile->id;

                foreach ($materials as $materialData) {
                    $materialId     = null;
                    $catalogMatches = $materialData['catalog_matches'] ?? [];

                    if (!empty($catalogMatches)) {
                        $materialId = $catalogMatches[0]['id'] ?? null;
                    }

                    if (!$materialId) {
                        $newMaterial = Material::create([
                            'name'        => $materialData['description'] ?? $materialData['keyword'] ?? 'Unnamed material',
                            'model'       => $materialData['reference'] ?? null,
                            'description' => $materialData['description'] ?? null,
                            'unit'        => $materialData['unit'] ?? 'ud',
                        ]);
                        $materialId = $newMaterial->id;
                    }

                    ProviderMaterial::create([
                        'provider_file_id' => $providerFileId,
                        'material_id'      => $materialId,
                        'reference'        => $materialData['reference'] ?? null,
                        'description'      => $materialData['description'] ?? null,
                        'quantity'         => $materialData['quantity'] ?? 1,
                        'discount'         => $materialData['discount'] ?? 0,
                        'price'            => $materialData['price'] ?? 0,
                    ]);
                }
            }
        } catch (Exception $e) {
            Log::error('[ProcessSingleImport] Error persisting to database', [
                'session_id' => $this->sessionId,
                'file'       => $this->fileName,
                'error'      => $e->getMessage(),
            ]);
        }

        return [
            'provider_id'      => $providerId,
            'provider_file_id' => $providerFileId,
        ];
    }

    private function updateFileEntry(ImportSession $importSession, array $fields): void
    {
        try {
            $importSession->refresh();
            $metadata = $importSession->metadata ?? [];
            $fileList = $metadata['import_files'] ?? [];

            $existingIdx = null;
            foreach ($fileList as $idx => $entry) {
                if (($entry['index'] ?? null) === $this->fileIndex) {
                    $existingIdx = $idx;
                    break;
                }
            }

            if ($existingIdx === null) {
                $fileList[]  = ['index' => $this->fileIndex, 'file_name' => $this->fileName];
                $existingIdx = array_key_last($fileList);
            }

            foreach ($fields as $key => $value) {
                if ($value === null) {
                    unset($fileList[$existingIdx][$key]);
                } else {
                    $fileList[$existingIdx][$key] = $value;
                }
            }

            usort($fileList, fn($a, $b) => ($a['index'] ?? 0) <=> ($b['index'] ?? 0));

            $metadata['import_files'] = $fileList;
            $importSession->update(['metadata' => $metadata]);
        } catch (Exception $e) {
            Log::error('[ProcessSingleImport] Error in updateFileEntry', [
                'import_session_id' => $this->importSessionId,
                'file_index'        => $this->fileIndex,
                'error'             => $e->getMessage(),
            ]);
        }
    }

    private function moveToStorage(string $filePath, string $storagePath): bool
    {
        $srcAbs = Storage::disk('local')->path($filePath);
        $dstAbs = Storage::disk('private')->path($storagePath);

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
            // Log warning
        }
    }

    public function failed(\Throwable $exception): void
    {
        $importSession = ImportSession::find($this->importSessionId);
        if ($importSession) {
            $this->updateFileEntry($importSession, [
                'status'       => 'error',
                'attempt'      => $this->tries,
                'max_attempts' => $this->tries,
                'error'        => $exception->getMessage(),
            ]);
        }

        $this->cleanupTempFile();
    }
}
