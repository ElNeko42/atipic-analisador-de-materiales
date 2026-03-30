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
            Log::error('[ProcessSingleImport] ImportSession no encontrada', [
                'import_session_id' => $this->importSessionId,
            ]);
            return;
        }

        $filePath     = $this->tempDir . '/' . $this->fileName;
        $absolutePath = Storage::disk('local')->path($filePath);

        if (!Storage::disk('local')->exists($filePath)) {
            Log::warning('[ProcessSingleImport] Archivo no encontrado', [
                'session_id' => $this->sessionId,
                'file'       => $filePath,
            ]);
            $this->updateFileEntry($importSession, [
                'status' => 'error',
                'error'  => 'Archivo no encontrado en temporal',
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
            Log::error('[ProcessSingleImport] Error enviando archivo a n8n', [
                'session_id' => $this->sessionId,
                'file'       => $this->fileName,
                'status'     => $response?->status(),
                'attempt'    => $this->attempts(),
                'body'       => substr($response?->body() ?? '', 0, 500),
            ]);

            $this->updateFileEntry($importSession, [
                'status'       => 'error',
                'attempt'      => $this->attempts(),
                'max_attempts' => $this->tries,
                'error'        => 'Error en el workflow (HTTP ' . ($response?->status() ?? '?') . ')',
            ]);

            throw new Exception(
                "[ProcessSingleImport] HTTP error {$response?->status()} para {$this->fileName}"
            );
        }

        $responseData = $response->json();
        $result       = $responseData[0] ?? $responseData;

        $proveedorExtraido  = $result['proveedor_extraido'] ?? null;
        $proveedorExistente = $result['proveedor_existente'] ?? null;
        $productos          = $result['productos'] ?? [];
        $resumen            = $result['resumen'] ?? [];
        $notas              = $result['notas'] ?? null;

        $storagePath = "imports/{$this->sessionId}/{$this->fileName}";
        $moved       = $this->moveToStorage($this->tempDir . '/' . $this->fileName, $storagePath);

        $this->updateFileEntry($importSession, [
            'status'             => 'completed',
            'attempt'            => null,
            'max_attempts'       => null,
            'provider_name'      => $proveedorExtraido['nombre'] ?? null,
            'total_products'     => $resumen['total_productos'] ?? count($productos),
            'matched_products'   => $resumen['con_match_catalogo'] ?? 0,
            'unmatched_products' => $resumen['sin_match_catalogo'] ?? 0,
            'match_percentage'   => $resumen['porcentaje_match'] ?? 0,
            'notas'              => $notas,
            'analyzed_at'        => now()->toISOString(),
            'n8n_result'         => $result,
            'stored_path'        => $moved ? $storagePath : null,
        ]);
    }

    private function persistToDatabase(?array $proveedorExtraido, ?array $proveedorExistente, array $productos): array
    {
        $providerId     = null;
        $providerFileId = null;

        try {
            if (!empty($proveedorExistente)) {
                $first      = is_array($proveedorExistente[0] ?? null) ? $proveedorExistente[0] : $proveedorExistente;
                $providerId = $first['id'] ?? null;
            }

            if (!$providerId && $proveedorExtraido) {
                $provider = Provider::create([
                    'name'    => $proveedorExtraido['nombre'] ?? 'Proveedor desconocido',
                    'nif'     => $proveedorExtraido['nif'] ?? null,
                    'address' => $proveedorExtraido['direccion'] ?? null,
                    'phone'   => $proveedorExtraido['telefono'] ?? null,
                    'email'   => $proveedorExtraido['email'] ?? null,
                    'website' => $proveedorExtraido['web'] ?? null,
                    'notes'   => $proveedorExtraido['contacto'] ?? null,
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

                foreach ($productos as $producto) {
                    $materialId    = null;
                    $coincidencias = $producto['coincidencias_catalogo'] ?? [];

                    if (!empty($coincidencias)) {
                        $materialId = $coincidencias[0]['id'] ?? null;
                    }

                    if (!$materialId) {
                        $material = Material::create([
                            'name'        => $producto['descripcion'] ?? $producto['keyword'] ?? 'Material sin nombre',
                            'model'       => $producto['referencia'] ?? null,
                            'description' => $producto['descripcion'] ?? null,
                            'unit'        => $producto['unidad'] ?? 'ud',
                        ]);
                        $materialId = $material->id;
                    }

                    ProviderMaterial::create([
                        'provider_file_id' => $providerFileId,
                        'material_id'      => $materialId,
                        'reference'        => $producto['referencia'] ?? null,
                        'description'      => $producto['descripcion'] ?? null,
                        'quantity'         => $producto['cantidad'] ?? 1,
                        'discount'         => $producto['descuento'] ?? 0,
                        'price'            => $producto['precio'] ?? 0,
                    ]);
                }
            }
        } catch (Exception $e) {
            Log::error('[ProcessSingleImport] Error persistiendo en BD', [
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
            Log::error('[ProcessSingleImport] Error en updateFileEntry', [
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
                Log::error('[ProcessSingleImport] get() devolvió null', [
                    'session_id' => $this->sessionId,
                    'file_path'  => $filePath,
                    'src_exists' => file_exists($srcAbs),
                ]);
                return false;
            }

            Storage::disk('private')->put($storagePath, $contents);

            if (!Storage::disk('private')->exists($storagePath)) {
                Log::error('[ProcessSingleImport] Archivo no existe en private tras put()', [
                    'session_id'   => $this->sessionId,
                    'storage_path' => $storagePath,
                    'dst_absolute' => $dstAbs,
                ]);
                return false;
            }

            Storage::disk('local')->delete($filePath);

            return true;
        } catch (Exception $e) {
            Log::error('[ProcessSingleImport] Excepción en moveToStorage', [
                'session_id' => $this->sessionId,
                'file'       => $filePath,
                'dest'       => $storagePath,
                'error'      => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::channel('jobs')->error('[ProcessSingleImport] Job fallido definitivamente', [
            'session_id' => $this->sessionId,
            'file'       => $this->fileName,
            'file_index' => $this->fileIndex,
            'error'      => $exception->getMessage(),
        ]);

        $importSession = ImportSession::find($this->importSessionId);
        if ($importSession) {
            $this->updateFileEntry($importSession, [
                'status'       => 'error',
                'attempt'      => $this->tries,
                'max_attempts' => $this->tries,
                'error'        => $exception->getMessage(),
            ]);
        }

        try {
            Storage::disk('local')->delete($this->tempDir . '/' . $this->fileName);
        } catch (Exception $e) {
        }
    }
}
