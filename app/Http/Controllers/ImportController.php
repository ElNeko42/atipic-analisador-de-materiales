<?php

namespace App\Http\Controllers;

use App\Http\Requests\Import\SaveImportRequest;
use App\Jobs\ProcessImportBatch;
use App\Models\ImportSession;
use App\Models\ImportSessionFile;
use App\Models\Material;
use App\Models\Provider;
use App\Models\ProviderFile;
use App\Models\ProviderMaterial;
use App\Services\N8nService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class ImportController extends Controller
{
    protected $n8nService;

    public function __construct(N8nService $n8nService)
    {
        $this->n8nService = $n8nService;
    }

    public function index($sessionId = null)
    {
        $user = Auth::user();

        $sessions = $user->importSessions()
            ->whereNull('deleted_at')
            ->orderByDesc('updated_at')
            ->get();

        $initialProgress = null;
        $initialResults  = [];

        if ($sessionId) {
            $currentSession = $user->importSessions()
                ->with('files')
                ->where('session_id', $sessionId)
                ->first();

            if ($currentSession) {
                $metadata = $currentSession->metadata ?? [];

                $initialProgress = [
                    'status'       => $metadata['status'] ?? null,
                    'import_files' => $this->serializeFiles($currentSession->files),
                    'total_files'  => $currentSession->files->count(),
                ];

                $status = $metadata['status'] ?? null;
                if (in_array($status, ['completed', 'completed_with_errors', 'error'])) {
                    $initialResults = $this->buildResults($currentSession->files);
                }
            }
        }

        return Inertia::render('Import', [
            'sessions'         => $sessions,
            'currentSessionId' => $sessionId,
            'initialProgress'  => $initialProgress,
            'initialResults'   => $initialResults,
            'agent'            => [
                'name'        => 'ValerIAn',
                'description' => __('File importer'),
                'avatar'      => asset('images/valerian-avatar.png'),
            ],
        ]);
    }

    public function process(Request $request)
    {
        $request->validate([
            'session_id' => 'required|string|max:255',
            'files'      => 'required|array|min:1|max:50',
            'files.*'    => [
                'required',
                'file',
                'max:10240',
                'mimetypes:application/pdf,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,application/zip,application/octet-stream,text/csv,text/plain',
                'extensions:pdf,xlsx,xls,csv',
            ],
        ]);

        $user      = Auth::user();
        $sessionId = $request->input('session_id');
        $files     = $request->file('files');
        $tempDir   = "import_temp/{$sessionId}";
        $fileNames = [];

        foreach ($files as $file) {
            $fileName = $file->getClientOriginalName();
            $stored   = Storage::disk('local')->putFileAs($tempDir, $file, $fileName);

            if ($stored === false) {
                return response()->json([
                    'error' => __('Could not save the file ":file". Check storage permissions.', ['file' => $fileName]),
                ], 500);
            }

            if (!Storage::disk('local')->exists($tempDir . '/' . $fileName)) {
                return response()->json([
                    'error' => __('Could not verify file ":file" after storage.', ['file' => $fileName]),
                ], 500);
            }

            $fileNames[] = $fileName;
        }

        $importSession = ImportSession::firstOrCreate(
            ['session_id' => $sessionId],
            [
                'user_id' => $user->id,
                'title'   => count($fileNames) . ' ' . (count($fileNames) === 1 ? 'document' : 'documents'),
            ]
        );
        $importSession->touch();

        $webhookUrl = config('services.n8n.import_webhook');
        $batch      = ProcessImportBatch::dispatch(
            importSession: $importSession,
            webhookUrl: $webhookUrl,
            tempDir: $tempDir,
            fileNames: $fileNames,
        );

        return response()->json([
            'session_id' => $sessionId,
            'batch_id'   => $batch->id,
            'total'      => count($fileNames),
        ]);
    }

    public function progress($sessionId)
    {
        $session = Auth::user()->importSessions()
            ->with('files')
            ->where('session_id', $sessionId)
            ->firstOrFail();

        $metadata = $session->metadata ?? [];
        $status   = $metadata['status'] ?? 'pending';

        $results = [];
        if (in_array($status, ['completed', 'completed_with_errors', 'error'])) {
            $results = $this->buildResults($session->files);
        }

        return response()->json([
            'status'       => $status,
            'import_files' => $this->serializeFiles($session->files),
            'total_files'  => $session->files->count(),
            'results'      => $results,
        ]);
    }

    public function searchMaterials(Request $request)
    {
        $request->validate([
            'q'           => 'required|string|min:2|max:255',
            'limit'       => 'nullable|integer|min:1|max:50',
            'provider_id' => 'nullable|integer|exists:providers,id',
        ]);

        $query      = $request->input('q');
        $limit      = $request->input('limit', 10);
        $providerId = $request->input('provider_id');

        $materials = Material::query()
            ->when($providerId, function ($q) use ($providerId) {
                $q->whereHas('providerMaterials', function ($q2) use ($providerId) {
                    $q2->whereHas('providerFile', fn($q3) => $q3->where('provider_id', $providerId));
                });
            })
            ->where(function ($q) use ($query) {
                $q->where('name', 'ILIKE', "%{$query}%")
                    ->orWhere('model', 'ILIKE', "%{$query}%")
                    ->orWhere('description', 'ILIKE', "%{$query}%");
            })
            ->select('id', 'name', 'model', 'description', 'unit', 'color', 'dimensions')
            ->orderBy('name')
            ->limit($limit)
            ->get();

        return response()->json([
            'materials' => $materials,
        ]);
    }

    public function save(SaveImportRequest $request, $sessionId)
    {
        set_time_limit(300);

        $session = Auth::user()->importSessions()
            ->where('session_id', $sessionId)
            ->firstOrFail();

        $results = $request->validated()['results'];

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

        try {
            DB::transaction(function () use ($results, &$summary, &$lists) {
                $resolvedProviders   = [];
                $createdProvidersMap = [];
                $updatedProvidersMap = [];
                $createdMaterialsMap = [];
                $linkedMaterialsMap  = [];

                foreach ($results as $result) {
                    $provData     = $result['provider'] ?? [];
                    $materialsArr = $result['materials'] ?? [];
                    $fileName     = $result['metadata']['fileName'] ?? __('Unknown document');

                    $nif      = isset($provData['nif']) && trim($provData['nif']) !== '' ? strtoupper(trim($provData['nif'])) : null;
                    $email    = isset($provData['email']) && trim($provData['email']) !== '' ? strtolower(trim($provData['email'])) : null;
                    $provName = trim($provData['name'] ?? '');

                    $cacheKey = $nif ? "nif_{$nif}" : ($provName ? "name_" . md5(strtolower($provName)) : null);

                    if ($cacheKey && isset($resolvedProviders[$cacheKey])) {
                        $provider = $resolvedProviders[$cacheKey];
                        $provider->update($this->mapProviderData($provData));
                        $summary['providers_updated']++;
                        $updatedProvidersMap[$provider->id] = $provider;
                    } else {
                        $provider = null;

                        if ($nif) {
                            $provider = Provider::where('nif', $nif)->first();
                        }

                        if (!$provider && $provName) {
                            $provider = Provider::where('name', $provName)->first();
                        }

                        if (!$provider && $email) {
                            $provider = Provider::where('email', $email)->first();
                        }

                        if ($provider) {
                            $updateData = $this->mapProviderData($provData);
                            if ($nif) {
                                $updateData['nif'] = $nif;
                            }
                            $provider->update($updateData);
                            $summary['providers_updated']++;
                            $updatedProvidersMap[$provider->id] = $provider;
                        } else {
                            $provider = Provider::create(array_merge(
                                $this->mapProviderData($provData),
                                $nif ? ['nif' => $nif] : []
                            ));
                            $summary['providers_created']++;
                            $createdProvidersMap[$provider->id] = $provider;
                        }

                        if ($cacheKey) {
                            $resolvedProviders[$cacheKey] = $provider;
                        }
                    }

                    $providerFile = ProviderFile::create([
                        'provider_id' => $provider->id,
                        'filename'    => $fileName,
                        'date'        => now()->toDateString(),
                        'uploaded_at' => now(),
                    ]);

                    foreach ($materialsArr as $materialData) {
                        $action     = $materialData['action'] ?? 'create';
                        $materialId = null;

                        if (in_array($action, ['link', 'search']) && !empty($materialData['selected_match'])) {
                            $materialId = $materialData['selected_match'];
                            $summary['materials_linked']++;

                            $mat = Material::find($materialId);
                            if ($mat && !isset($linkedMaterialsMap[$materialId])) {
                                $linkedMaterialsMap[$materialId] = [
                                    'name'                 => $mat->name,
                                    'model'                => $mat->model,
                                    'description'          => $mat->description,
                                    'color'                => $mat->color,
                                    'dimensions'           => $mat->dimensions,
                                    'unit'                 => $mat->unit,
                                    'provider'             => $provider->name,
                                    'reference'            => $materialData['reference'] ?? null,
                                    'provider_description' => $materialData['provider_description'] ?? null,
                                    'quantity'             => is_numeric($materialData['quantity'] ?? null) ? (float) $materialData['quantity'] : null,
                                    'discount'             => is_numeric($materialData['discount'] ?? null) ? (float) $materialData['discount'] : null,
                                    'price'                => is_numeric($materialData['price'] ?? null) ? number_format((float) $materialData['price'], 2) : null,
                                ];
                            }
                        } elseif ($action === 'create' || empty($materialData['selected_match'])) {
                            $materialName = trim($materialData['proposed_name'] ?? '')
                                ?: trim($materialData['name'] ?? '')
                                ?: trim($materialData['provider_description'] ?? '')
                                ?: __('Unnamed material');

                            $model      = $materialData['model'] ?? null;
                            $color      = $materialData['color'] ?? null;
                            $dimensions = $materialData['dimensions'] ?? null;

                            $keywords = $materialData['keywords'] ?? [];
                            if (!empty($materialData['keyword'])) {
                                $kw = strtolower(trim($materialData['keyword']));
                                if (!in_array($kw, array_map('strtolower', $keywords))) {
                                    array_unshift($keywords, $kw);
                                }
                            }

                            $materialQuery = Material::where('name', $materialName);

                            if ($model !== null) {
                                $materialQuery->where('model', $model);
                            } else {
                                $materialQuery->whereNull('model');
                            }

                            if ($color !== null) {
                                $materialQuery->where('color', $color);
                            } else {
                                $materialQuery->whereNull('color');
                            }

                            if ($dimensions !== null) {
                                $materialQuery->where('dimensions', $dimensions);
                            } else {
                                $materialQuery->whereNull('dimensions');
                            }

                            $existingMaterial = $materialQuery->first();

                            if ($existingMaterial) {
                                $updateData = [];

                                if (!empty(trim($materialData['material_description'] ?? ''))) {
                                    $updateData['description'] = $materialData['material_description'];
                                }
                                if (!empty(trim($materialData['unit'] ?? ''))) {
                                    $updateData['unit'] = $materialData['unit'];
                                }
                                if (!empty($keywords)) {
                                    $updateData['tags'] = json_encode($keywords);
                                }

                                if (!empty($updateData)) {
                                    $existingMaterial->update($updateData);
                                }

                                $materialId = $existingMaterial->id;
                                $summary['materials_linked']++;

                                if (!isset($linkedMaterialsMap[$materialId])) {
                                    $linkedMaterialsMap[$materialId] = [
                                        'name'                 => $existingMaterial->name,
                                        'model'                => $existingMaterial->model,
                                        'description'          => $existingMaterial->description,
                                        'color'                => $existingMaterial->color,
                                        'dimensions'           => $existingMaterial->dimensions,
                                        'unit'                 => $existingMaterial->unit,
                                        'provider'             => $provider->name,
                                        'reference'            => $materialData['reference'] ?? null,
                                        'provider_description' => $materialData['provider_description'] ?? null,
                                        'quantity'             => is_numeric($materialData['quantity'] ?? null) ? (float) $materialData['quantity'] : null,
                                        'discount'             => is_numeric($materialData['discount'] ?? null) ? (float) $materialData['discount'] : null,
                                        'price'                => is_numeric($materialData['price'] ?? null) ? number_format((float) $materialData['price'], 2) : null,
                                    ];
                                }
                            } else {
                                $newMaterial = Material::create([
                                    'name'        => $materialName,
                                    'model'       => $model,
                                    'description' => $materialData['material_description'] ?? null,
                                    'color'       => $color,
                                    'dimensions'  => $dimensions,
                                    'unit'        => $materialData['unit'] ?? 'ud',
                                    'tags'        => !empty($keywords) ? json_encode($keywords) : null,
                                ]);

                                $materialId = $newMaterial->id;
                                $summary['materials_created']++;

                                $createdMaterialsMap[$materialId] = [
                                    'name'                 => $newMaterial->name,
                                    'model'                => $newMaterial->model,
                                    'description'          => $newMaterial->description,
                                    'color'                => $newMaterial->color,
                                    'dimensions'           => $newMaterial->dimensions,
                                    'unit'                 => $newMaterial->unit,
                                    'provider'             => $provider->name,
                                    'reference'            => $materialData['reference'] ?? null,
                                    'provider_description' => $materialData['provider_description'] ?? null,
                                    'quantity'             => is_numeric($materialData['quantity'] ?? null) ? (float) $materialData['quantity'] : null,
                                    'discount'             => is_numeric($materialData['discount'] ?? null) ? (float) $materialData['discount'] : null,
                                    'price'                => is_numeric($materialData['price'] ?? null) ? number_format((float) $materialData['price'], 2) : null,
                                ];
                            }
                        }

                        if (!$materialId) {
                            continue;
                        }

                        ProviderMaterial::create([
                            'provider_file_id' => $providerFile->id,
                            'material_id'      => $materialId,
                            'reference'        => $materialData['reference'] ?? null,
                            'description'      => $materialData['provider_description'] ?? null,
                            'quantity'         => is_numeric($materialData['quantity'] ?? null) ? (float) $materialData['quantity'] : 1,
                            'discount'         => is_numeric($materialData['discount'] ?? null) ? (float) $materialData['discount'] : 0,
                            'price'            => is_numeric($materialData['price'] ?? null) ? (float) $materialData['price'] : 0,
                        ]);
                    }

                    $summary['files_processed']++;
                }

                $lists['providers_created'] = array_values(array_map(fn($p) => [
                    'name'    => $p->name,
                    'nif'     => $p->nif,
                    'email'   => $p->email,
                    'phone'   => $p->phone,
                    'address' => $p->address,
                    'website' => $p->website,
                    'notes'   => $p->notes,
                ], $createdProvidersMap));

                $lists['providers_updated'] = array_values(array_map(fn($p) => [
                    'name'    => $p->name,
                    'nif'     => $p->nif,
                    'email'   => $p->email,
                    'phone'   => $p->phone,
                    'address' => $p->address,
                    'website' => $p->website,
                    'notes'   => $p->notes,
                ], $updatedProvidersMap));

                $lists['materials_created'] = array_values($createdMaterialsMap);
                $lists['materials_linked']  = array_values($linkedMaterialsMap);
            });
        } catch (Exception $e) {
            return response()->json([
                'error'   => __('Error saving import. Please try again.'),
                'details' => $e->getMessage(),
            ], 500);
        }

        $this->deleteSessionFiles($session);
        $session->forceDelete();

        return response()->json([
            'message' => __('Import saved successfully.'),
            'summary' => array_merge($summary, ['lists' => $lists]),
        ]);
    }

    private function serializeFiles($files): array
    {
        return $files->map(fn($f) => [
            'index'           => $f->index,
            'file_name'       => $f->file_name,
            'status'          => $f->status,
            'attempt'         => $f->attempt,
            'max_attempts'    => $f->max_attempts,
            'error'           => $f->error,
            'provider_name'   => $f->provider['name'] ?? null,
            'total_materials' => $f->summary['total_materials'] ?? null,
            'stored_path'     => $f->stored_path,
        ])->values()->toArray();
    }

    private function buildResults($files): array
    {
        $raw = [];
        foreach ($files as $file) {
            if (empty($file->provider) && empty($file->materials)) {
                continue;
            }

            $raw[] = [
                'extracted_provider' => $file->provider,
                'materials'          => $file->materials ?? [],
                'summary'            => $file->summary,
                'notes'              => $file->notes,
                'metadata'           => ['fileName' => $file->file_name],
                '_file_index'        => $file->index,
                '_stored_path'       => $file->stored_path,
            ];
        }

        return $this->resolveProviderRelationships($raw);
    }

    private function resolveProviderRelationships(array $results): array
    {
        if (empty($results)) {
            return $results;
        }

        $normalise = fn(string $s): string =>
        preg_replace('/\s+/', ' ', trim(
            iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', mb_strtolower($s)) ?: mb_strtolower($s)
        ));

        $cleanNif = fn(?string $nif): ?string =>
        $nif && trim($nif) !== '' ? strtoupper(preg_replace('/\s+/', '', trim($nif))) : null;

        $nifs   = [];
        $names  = [];
        foreach ($results as $r) {
            $prov = $r['extracted_provider'] ?? [];
            $nif  = $cleanNif($prov['nif'] ?? null);
            $name = trim($prov['name'] ?? '');
            if ($nif)  $nifs[]  = $nif;
            if ($name) $names[] = $name;
        }

        $dbProviders = Provider::query()
            ->when(!empty($nifs), fn($q) => $q->orWhereIn('nif', $nifs))
            ->when(!empty($names), fn($q) => $q->orWhereIn('name', $names))
            ->get(['id', 'nif', 'name']);

        $dbByNif  = $dbProviders->whereNotNull('nif')
            ->mapWithKeys(fn($p) => [strtoupper(trim($p->nif)) => $p->id]);
        $dbByName = $dbProviders
            ->mapWithKeys(fn($p) => [$normalise($p->name) => $p->id]);

        $seenByNif  = [];
        $seenByName = [];

        foreach ($results as $idx => &$r) {
            $prov = $r['extracted_provider'] ?? [];
            $nif  = $cleanNif($prov['nif'] ?? null);
            $name = trim($prov['name'] ?? '');
            $norm = $name !== '' ? $normalise($name) : null;

            $existingId = null;
            if ($nif && isset($dbByNif[$nif])) {
                $existingId = $dbByNif[$nif];
            } elseif ($norm && isset($dbByName[$norm])) {
                $existingId = $dbByName[$norm];
            }
            $r['existing_provider_id'] = $existingId;

            $relatedIdx = null;

            if ($nif && isset($seenByNif[$nif])) {
                $relatedIdx = $seenByNif[$nif];
            } elseif ($norm && isset($seenByName[$norm])) {
                $relatedIdx = $seenByName[$norm];
            }

            $r['related_provider_idx'] = $relatedIdx;

            if ($relatedIdx === null) {
                if ($nif)  $seenByNif[$nif]   = $idx;
                if ($norm) $seenByName[$norm]  = $idx;
            }
        }
        unset($r);

        return $results;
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

    private function deleteSessionFiles(ImportSession $session): void
    {
        $sessionId = $session->session_id;

        foreach ($session->files as $file) {
            if ($file->stored_path && Storage::disk('private')->exists($file->stored_path)) {
                try {
                    Storage::disk('private')->delete($file->stored_path);
                } catch (Exception $e) {
                }
            }
        }

        $importDir = "imports/{$sessionId}";
        try {
            if (Storage::disk('private')->exists($importDir)) {
                Storage::disk('private')->deleteDirectory($importDir);
            }
        } catch (Exception $e) {
        }

        $tempDir = "import_temp/{$sessionId}";
        try {
            if (Storage::disk('local')->exists($tempDir)) {
                Storage::disk('local')->deleteDirectory($tempDir);
            }
        } catch (Exception $e) {
        }
    }

    public function processMessage(Request $request)
    {
        set_time_limit(300);

        $user = Auth::user();
        if (!$user) {
            return response()->json(['error' => 'Not authenticated'], 401);
        }

        $validated = $request->validate([
            'session_id' => 'required|string|max:255',
            'message'    => 'nullable|string|max:5000',
            'file_name'  => 'nullable|string|max:255',
            'mime_type'  => 'nullable|string|max:100',
            'data'       => 'nullable|string',
        ]);

        $sessionId   = $validated['session_id'];
        $messageText = $validated['message'] ?? '';
        $hasFile     = !empty($validated['data']);

        if (!$hasFile && !$messageText) {
            return response()->json([
                'error'          => 'You must write a message or attach a file.',
                'message_status' => 'empty_request',
            ], 422);
        }

        if ($hasFile) {
            $allowedMimes = [
                'application/pdf',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'text/csv',
            ];

            if (!in_array($validated['mime_type'] ?? '', $allowedMimes)) {
                return response()->json([
                    'error'          => 'File type not allowed. Supported types: PDF, Excel, CSV.',
                    'message_status' => 'invalid_file_type',
                ], 422);
            }

            $estimatedSize = (int) (strlen($validated['data']) * 0.75);
            $maxBytes      = 10 * 1024 * 1024;
            if ($estimatedSize > $maxBytes) {
                return response()->json([
                    'error'          => 'The file exceeds the maximum size of 10 MB.',
                    'message_status' => 'file_too_large',
                ], 422);
            }
        }

        $session = ImportSession::firstOrCreate(
            ['session_id' => $sessionId],
            [
                'user_id' => $user->id,
                'title'   => Str::limit($messageText ?: ($validated['file_name'] ?? __('New Import')), 80),
            ]
        );

        $session->touch();

        $n8nPayload = [
            'sessionId'       => $sessionId,
            'importSessionId' => $session->id,
            'userId'          => $user->id,
            'message'         => $messageText,
            'data'            => $validated['data'] ?? null,
            'fileName'        => $validated['file_name'] ?? null,
            'mimeType'        => $validated['mime_type'] ?? null,
        ];

        try {
            $responseData = $this->n8nService->sendImportMessage($n8nPayload);
        } catch (Exception $e) {
            return response()->json([
                'error'          => 'Unexpected error processing the message.',
                'message_status' => 'unexpected_error',
            ], 500);
        }

        if (is_array($responseData) && isset($responseData[0])) {
            $responseData = $responseData[0];
        }

        $output = $responseData['output']
            ?? $responseData['output']['output']
            ?? $responseData['message']
            ?? null;

        if (!$output) {
            $output = __('The assistant has processed your request but returned no response.');
        }

        return response()->json([
            'output'            => $output,
            'session_id'        => $sessionId,
            'import_session_id' => $session->id,
            'message_status'    => 'ok',
        ]);
    }

    public function previewFile($sessionId, $fileIndex)
    {
        $session = Auth::user()->importSessions()
            ->where('session_id', $sessionId)
            ->firstOrFail();

        $fileEntry = $session->files()
            ->where('index', (int) $fileIndex)
            ->first();

        if (!$fileEntry) {
            abort(404, __('File not found.'));
        }

        if (empty($fileEntry->stored_path)) {
            abort(404, __('File not available. The original document could not be stored.'));
        }

        $storedPath = $fileEntry->stored_path;

        if (!Storage::disk('private')->exists($storedPath)) {
            abort(404, __('File not found in storage.'));
        }

        $fileName     = $fileEntry->file_name ?: basename($storedPath);
        $absolutePath = Storage::disk('private')->path($storedPath);
        $mimeType     = Storage::disk('private')->mimeType($storedPath) ?: 'application/octet-stream';

        return response()->stream(
            function () use ($absolutePath) {
                $stream = fopen($absolutePath, 'rb');
                fpassthru($stream);
                fclose($stream);
            },
            200,
            [
                'Content-Type'        => $mimeType,
                'Content-Disposition' => 'inline; filename="' . rawurlencode($fileName) . '"',
                'Content-Length'      => filesize($absolutePath),
                'Cache-Control'       => 'private, no-store',
            ]
        );
    }

    public function searchProviders(Request $request)
    {
        $request->validate([
            'q'     => 'required|string|min:2|max:255',
            'limit' => 'nullable|integer|min:1|max:50',
        ]);

        $query = $request->input('q');
        $limit = $request->input('limit', 10);

        $providers = Provider::query()
            ->where(function ($q) use ($query) {
                $q->where('name', 'ILIKE', "%{$query}%")
                    ->orWhere('nif', 'ILIKE', "%{$query}%")
                    ->orWhere('email', 'ILIKE', "%{$query}%");
            })
            ->select('id', 'name', 'nif', 'email', 'phone', 'address', 'website', 'notes')
            ->orderBy('name')
            ->limit($limit)
            ->get();

        return response()->json([
            'providers' => $providers,
        ]);
    }

    public function destroy($sessionId)
    {
        $session = Auth::user()->importSessions()
            ->where('session_id', $sessionId)
            ->firstOrFail();

        $this->deleteSessionFiles($session);
        $session->forceDelete();

        return response()->noContent();
    }
}
