<?php

namespace App\Jobs;

use App\Models\ImportSession;
use App\Models\Material;
use App\Models\Provider;
use App\Models\ProviderFile;
use App\Models\ProviderMaterial;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProcessImportSave implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 600;

    public function __construct(
        private readonly ImportSession $session,
        private readonly array $results,
    ) {}


    public function uniqueId()
    {
        return $this->session->id;
    }

    public function handle(): void
    {
        $this->updateSessionStatus('saving');

        Log::channel('jobs')->info('ProcessImportSave: START', [
            'session_id'    => $this->session->session_id,
            'results_count' => count($this->results),
        ]);

        $summary = [
            'providers_created' => 0,
            'providers_updated' => 0,
            'materials_created' => 0,
            'materials_linked'  => 0,
            'files_processed'   => 0,
        ];

        $lists = [
            'providers_created' => [],
            'providers_updated' => [],
            'materials_created' => [],
            'materials_linked'  => [],
        ];

        $providerCache = [];

        foreach ($this->results as $resultIdx => $result) {
            $provData     = $result['provider'] ?? [];
            $materialsArr = $result['materials'] ?? [];
            $importSessionFileId = $result['metadata']['importSessionFileId'] ?? null;

            Log::channel('jobs')->info('ProcessImportSave: result iteration', [
                'result_idx'      => $resultIdx,
                'provider_name'   => $provData['name'] ?? null,
                'materials_count' => count($materialsArr),
                'import_file_id'  => $importSessionFileId,
            ]);

            [$provider, $providerAction] = $this->resolveOrCreateProvider($provData, $providerCache);

            if ($providerAction === 'created') {
                $summary['providers_created']++;
                $lists['providers_created'][$provider->id] ??= $this->mapProviderFields($provider);
            } else {
                $summary['providers_updated']++;
                $lists['providers_updated'][$provider->id] ??= $this->mapProviderFields($provider);
            }

            $resolvedMaterials = [];
            $skipped = 0;

            foreach ($materialsArr as $matIdx => $materialData) {
                [$material, $materialAction] = $this->resolveOrCreateMaterial($materialData);

                if ($material === null) {
                    $skipped++;
                    Log::channel('jobs')->warning('ProcessImportSave: material SKIPPED (null)', [
                        'result_idx'     => $resultIdx,
                        'material_idx'   => $matIdx,
                        'action'         => $materialData['action'] ?? null,
                        'selected_match' => $materialData['selected_match'] ?? null,
                        'name'           => $materialData['name'] ?? null,
                        'proposed_name'  => $materialData['proposed_name'] ?? null,
                    ]);
                    continue;
                }

                if ($materialAction === 'created') {
                    $summary['materials_created']++;
                    $lists['materials_created'][$material->id] ??= $this->buildMaterialEntry($material, $provider, $materialData);
                } else {
                    $summary['materials_linked']++;
                    $lists['materials_linked'][$material->id] ??= $this->buildMaterialEntry($material, $provider, $materialData);
                }

                $resolvedMaterials[] = ['material' => $material, 'data' => $materialData];
            }

            Log::channel('jobs')->info('ProcessImportSave: resolved materials', [
                'result_idx' => $resultIdx,
                'resolved'   => count($resolvedMaterials),
                'skipped'    => $skipped,
            ]);

            try {
                DB::transaction(function () use ($provider, $importSessionFileId, $resolvedMaterials, $resultIdx) {
                    $providerFile = ProviderFile::create([
                        'provider_id'            => $provider->id,
                        'import_session_file_id' => $importSessionFileId,
                        'date'                   => null,
                        'uploaded_at'            => now(),
                    ]);

                    $importSessionFile = $this->session->files->firstWhere('id', $importSessionFileId);
                    if ($importSessionFile && $importSessionFile->file_path && Storage::disk('private')->exists($importSessionFile->file_path)) {
                        $fileName = basename($importSessionFile->file_path);
                        $destPath = "provider_files/{$providerFile->id}/{$fileName}";
                        Storage::disk('private')->move($importSessionFile->file_path, $destPath);
                        $providerFile->update(['file_path' => $destPath]);
                    }

                    $rows = [];
                    $now  = now();

                    foreach ($resolvedMaterials as ['material' => $material, 'data' => $materialData]) {
                        $quantity = is_numeric($materialData['quantity'] ?? null) ? max(0, (float) $materialData['quantity']) : 1;
                        $discount = is_numeric($materialData['discount'] ?? null) ? max(0, min(100, (float) $materialData['discount'])) : 0;
                        $price    = is_numeric($materialData['price']    ?? null) ? max(0, (float) $materialData['price']) : 0;

                        $computedTotal = round($price * $quantity * (1 - $discount / 100), 2);
                        $rawTotal = is_numeric($materialData['total_price'] ?? null) ? max(0, (float) $materialData['total_price']) : null;

                        if ($rawTotal === null) {
                            $totalPrice = $computedTotal;
                        } elseif (abs($rawTotal - $computedTotal) > 0.02) {
                            $totalPrice = $computedTotal;
                        } else {
                            $totalPrice = round($rawTotal, 2);
                        }

                        $rows[] = [
                            'provider_file_id' => $providerFile->id,
                            'material_id'      => $material->id,
                            'reference'        => $materialData['reference'] ?? null,
                            'description'      => $materialData['provider_description'] ?? '',
                            'quantity'         => $quantity,
                            'discount'         => $discount,
                            'price'            => $price,
                            'unit_price'       => $price,
                            'total_price'      => $totalPrice,
                            'created_at'       => $now,
                            'updated_at'       => $now,
                        ];
                    }

                    Log::channel('jobs')->info('ProcessImportSave: inserting rows', [
                        'result_idx'       => $resultIdx,
                        'provider_file_id' => $providerFile->id,
                        'rows_count'       => count($rows),
                        'first_row'        => $rows[0] ?? null,
                    ]);

                    if (!empty($rows)) {
                        ProviderMaterial::insert($rows);
                        Log::channel('jobs')->info('ProcessImportSave: inserted OK', [
                            'result_idx' => $resultIdx,
                            'count'      => count($rows),
                        ]);
                    } else {
                        Log::channel('jobs')->warning('ProcessImportSave: NO ROWS to insert', [
                            'result_idx' => $resultIdx,
                        ]);
                    }
                });

                $summary['files_processed']++;
            } catch (Exception $e) {
                Log::channel('jobs')->error('ProcessImportSave: micro-transaction failed', [
                    'session_id'             => $this->session->session_id,
                    'import_session_file_id' => $importSessionFileId,
                    'result_idx'             => $resultIdx,
                    'error'                  => $e->getMessage(),
                    'trace'                  => $e->getTraceAsString(),
                ]);
            }
        }

        $lists['providers_created'] = array_values($lists['providers_created']);
        $lists['providers_updated'] = array_values($lists['providers_updated']);
        $lists['materials_created'] = array_values($lists['materials_created']);
        $lists['materials_linked']  = array_values($lists['materials_linked']);

        Log::channel('jobs')->info('ProcessImportSave: FINISHED', ['summary' => $summary]);

        $this->deleteSessionFiles();
        $this->updateSessionStatus('saved', array_merge($summary, ['lists' => $lists]));
    }

    public function failed(Exception $e): void
    {
        Log::channel('jobs')->error('ProcessImportSave: job failed', [
            'session_id' => $this->session->session_id,
            'error'      => $e->getMessage(),
        ]);

        $this->updateSessionStatus('save_error', [], $e->getMessage());
    }

    private function updateSessionStatus(string $status, array $summary = [], ?string $error = null): void
    {
        $updateData = ['status' => $status];
        if (!empty($summary)) {
            $updateData['summary'] = $summary;
        }
        if ($error !== null) {
            $updateData['error'] = $error;
        }

        $this->session->update($updateData);
    }

    private function deleteSessionFiles(): void
    {
        $sessionId = $this->session->session_id;

        foreach ($this->session->files as $file) {
            if ($file->file_path && Storage::disk('private')->exists($file->file_path)) {
                try {
                    Storage::disk('private')->delete($file->file_path);
                } catch (Exception $e) {
                }
            }
        }

        foreach (
            [
                ['private', "imports/{$sessionId}"],
                ['local',   "import_temp/{$sessionId}"],
            ] as [$disk, $dir]
        ) {
            try {
                if (Storage::disk($disk)->exists($dir)) {
                    Storage::disk($disk)->deleteDirectory($dir);
                }
            } catch (Exception $e) {
            }
        }
    }

    private function resolveOrCreateProvider(array $provData, array &$cache): array
    {
        $nif      = isset($provData['nif']) && trim($provData['nif']) !== ''
            ? strtoupper(trim($provData['nif']))
            : null;
        $email    = isset($provData['email']) && trim($provData['email']) !== ''
            ? strtolower(trim($provData['email']))
            : null;
        $provName = trim($provData['name'] ?? '');

        $cacheKey = $nif
            ? "nif_{$nif}"
            : ($provName ? 'name_' . md5(strtolower($provName)) : null);

        if ($cacheKey && isset($cache[$cacheKey])) {
            $provider = $cache[$cacheKey];
            $provider->update($this->mapProviderData($provData));

            return [$provider, 'updated'];
        }

        $provider = null;

        if ($nif)      $provider = Provider::where('nif', $nif)->first();
        if (!$provider && $provName) $provider = Provider::where('name', $provName)->first();
        if (!$provider && $email)    $provider = Provider::where('email', $email)->first();

        if ($provider) {
            $updateData = $this->mapProviderData($provData);
            if ($nif) $updateData['nif'] = $nif;
            $provider->update($updateData);
            $action = 'updated';
        } else {
            $provider = Provider::create(array_merge(
                $this->mapProviderData($provData),
                $nif ? ['nif' => $nif] : []
            ));
            $action = 'created';
        }

        if ($cacheKey) $cache[$cacheKey] = $provider;

        return [$provider, $action];
    }

    private function resolveOrCreateMaterial(array $materialData): array
    {
        $action = $materialData['action'] ?? 'create';

        if (in_array($action, ['link', 'search']) && !empty($materialData['selected_match'])) {
            return [Material::find($materialData['selected_match']), 'linked'];
        }

        $materialName = trim($materialData['proposed_name'] ?? '')
            ?: trim($materialData['name'] ?? '')
            ?: trim($materialData['provider_description'] ?? '')
            ?: __('Unnamed material');

        $model      = $materialData['model'] ?? null;
        $color      = $materialData['color'] ?? null;
        $dimensions = $materialData['dimensions'] ?? null;
        $keywords   = $this->buildKeywords($materialData);

        $existing = Material::where('name', $materialName)
            ->when($model !== null, fn($q) => $q->where('model', $model), fn($q) => $q->whereNull('model'))
            ->when($color !== null, fn($q) => $q->where('color', $color), fn($q) => $q->whereNull('color'))
            ->when($dimensions !== null, fn($q) => $q->where('dimensions', $dimensions), fn($q) => $q->whereNull('dimensions'))
            ->first();

        if ($existing) {
            $updateData = array_filter([
                'description' => !empty(trim($materialData['material_description'] ?? '')) ? $materialData['material_description'] : null,
                'unit'        => !empty(trim($materialData['unit'] ?? '')) ? $materialData['unit'] : null,
                'tags'        => !empty($keywords) ? json_encode($keywords) : null,
            ]);

            if ($updateData) $existing->update($updateData);

            return [$existing, 'linked'];
        }

        $material = Material::create([
            'name'        => $materialName,
            'model'       => $model,
            'description' => $materialData['material_description'] ?? null,
            'color'       => $color,
            'dimensions'  => $dimensions,
            'unit'        => $materialData['unit'] ?? 'ud',
            'tags'        => !empty($keywords) ? json_encode($keywords) : null,
        ]);

        return [$material, 'created'];
    }

    private function buildKeywords(array $materialData): array
    {
        $keywords = $materialData['keywords'] ?? [];

        if (!empty($materialData['keyword'])) {
            $kw = strtolower(trim($materialData['keyword']));
            if (!in_array($kw, array_map('strtolower', $keywords))) {
                array_unshift($keywords, $kw);
            }
        }

        return $keywords;
    }

    private function buildMaterialEntry(Material $material, Provider $provider, array $materialData): array
    {
        return [
            'name'                 => $material->name,
            'model'                => $material->model,
            'description'          => $material->description,
            'color'                => $material->color,
            'dimensions'           => $material->dimensions,
            'unit'                 => $material->unit,
            'provider'             => $provider->name,
            'reference'            => $materialData['reference'] ?? null,
            'provider_description' => $materialData['provider_description'] ?? null,
            'quantity'             => is_numeric($materialData['quantity'] ?? null) ? (float) $materialData['quantity'] : null,
            'discount'             => is_numeric($materialData['discount'] ?? null) ? (float) $materialData['discount'] : null,
            'price'                => is_numeric($materialData['price'] ?? null) ? number_format((float) $materialData['price'], 2) : null,
            'total_price'          => is_numeric($materialData['total_price'] ?? null) ? number_format((float) $materialData['total_price'], 2) : null,
        ];
    }

    private function mapProviderFields(Provider $provider): array
    {
        return [
            'name'    => $provider->name,
            'nif'     => $provider->nif,
            'email'   => $provider->email,
            'phone'   => $provider->phone,
            'address' => $provider->address,
            'website' => $provider->website,
            'notes'   => $provider->notes,
        ];
    }

    private function mapProviderData(array $provData): array
    {
        return [
            'name'    => trim($provData['name'] ?? __('Unnamed provider')),
            'email'   => $provData['email'] ?? null,
            'phone'   => $provData['phone'] ?? null,
            'address' => $provData['address'] ?? null,
            'website' => $provData['website'] ?? null,
            'notes'   => $provData['contact'] ?? null,
        ];
    }
}
