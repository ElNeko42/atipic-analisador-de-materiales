<?php

namespace App\Http\Controllers;

use App\Http\Requests\Import\SaveImportRequest;
use App\Jobs\ProcessImportBatch;
use App\Models\ImportSession;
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
                ->where('session_id', $sessionId)
                ->first();

            if ($currentSession) {
                $metadata = $currentSession->metadata ?? [];
                $initialProgress = [
                    'status'       => $metadata['status'] ?? null,
                    'import_files' => $metadata['import_files'] ?? [],
                    'total_files'  => $metadata['total_files'] ?? 0,
                ];

                $status = $metadata['status'] ?? null;
                if (in_array($status, ['completed', 'completed_with_errors'])) {
                    foreach ($metadata['import_files'] ?? [] as $file) {
                        if (isset($file['n8n_result'])) {
                            $result                 = $file['n8n_result'];
                            $result['_file_index']  = $file['index'] ?? null;
                            $result['_stored_path'] = $file['stored_path'] ?? null;
                            $initialResults[]       = $result;
                        }
                    }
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
            'session_id'        => 'required|string|max:255',
            'files'             => 'required|array|min:1',
            'files.*.data'      => 'required|string',
            'files.*.file_name' => 'required|string|max:255',
            'files.*.mime_type' => 'required|string|max:100',
        ]);

        $user      = Auth::user();
        $sessionId = $request->input('session_id');
        $files     = $request->input('files');

        $allowedMimes = [
            'application/pdf',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'text/csv',
        ];

        $tempDir   = "import_temp/{$sessionId}";
        $fileNames = [];

        foreach ($files as $file) {
            if (!in_array($file['mime_type'], $allowedMimes)) {
                return response()->json([
                    'error' => __('Only PDF, Excel or CSV files are accepted.') . " ({$file['file_name']})",
                ], 422);
            }

            $estimatedSize = (int) (strlen($file['data']) * 0.75);
            if ($estimatedSize > 10 * 1024 * 1024) {
                return response()->json([
                    'error' => __('The file exceeds the maximum size of 10 MB.') . " ({$file['file_name']})",
                ], 422);
            }

            $data = base64_decode($file['data']);
            Storage::disk('local')->put("{$tempDir}/{$file['file_name']}", $data);
            $fileNames[] = $file['file_name'];
        }

        $importSession = ImportSession::firstOrCreate(
            ['session_id' => $sessionId],
            [
                'user_id' => $user->id,
                'title'   => count($fileNames) . ' ' . (count($fileNames) === 1 ? 'documento' : 'documentos'),
            ]
        );
        $importSession->touch();

        $webhookUrl = config('services.n8n.import_webhook');
        $batch      = ProcessImportBatch::dispatch(
            importSession: $importSession,
            webhookUrl:    $webhookUrl,
            tempDir:       $tempDir,
            fileNames:     $fileNames,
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
            ->where('session_id', $sessionId)
            ->firstOrFail();

        $metadata    = $session->metadata ?? [];
        $status      = $metadata['status'] ?? 'pending';
        $importFiles = $metadata['import_files'] ?? [];

        $results = [];
        if (in_array($status, ['completed', 'completed_with_errors'])) {
            foreach ($importFiles as $file) {
                if (isset($file['n8n_result'])) {
                    $result                 = $file['n8n_result'];
                    $result['_file_index']  = $file['index'] ?? null;
                    $result['_stored_path'] = $file['stored_path'] ?? null;
                    $results[]              = $result;
                }
            }
        }

        return response()->json([
            'status'       => $status,
            'import_files' => $importFiles,
            'total_files'  => $metadata['total_files'] ?? 0,
            'results'      => $results,
        ]);
    }

    public function searchMaterials(Request $request)
    {
        $request->validate([
            'q'     => 'required|string|min:2|max:255',
            'limit' => 'nullable|integer|min:1|max:50',
        ]);

        $query = $request->input('q');
        $limit = $request->input('limit', 10);

        $materials = Material::query()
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

        try {
            DB::transaction(function () use ($results, &$summary) {
                $resolvedProviders = [];

                foreach ($results as $result) {
                    $provData  = $result['proveedor_extraido'] ?? [];
                    $productos = $result['productos'] ?? [];
                    $fileName  = $result['metadata']['fileName'] ?? __('Unknown document');

                    $nif      = isset($provData['nif']) && trim($provData['nif']) !== '' ? strtoupper(trim($provData['nif'])) : null;
                    $email    = isset($provData['email']) && trim($provData['email']) !== '' ? strtolower(trim($provData['email'])) : null;
                    $provName = trim($provData['nombre'] ?? '');

                    $cacheKey = $nif ? "nif_{$nif}" : ($provName ? "name_" . md5(strtolower($provName)) : null);

                    if ($cacheKey && isset($resolvedProviders[$cacheKey])) {
                        $provider = $resolvedProviders[$cacheKey];
                        $provider->update($this->mapProviderData($provData));
                        $summary['providers_updated']++;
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
                        } else {
                            $provider = Provider::create(array_merge(
                                $this->mapProviderData($provData),
                                $nif ? ['nif' => $nif] : []
                            ));
                            $summary['providers_created']++;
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

                    foreach ($productos as $producto) {
                        $action     = $producto['action'] ?? 'create';
                        $materialId = null;

                        if (in_array($action, ['link', 'search']) && !empty($producto['selected_match'])) {
                            $materialId = $producto['selected_match'];
                            $summary['materials_linked']++;
                        } elseif ($action === 'create' || empty($producto['selected_match'])) {
                            $materialName = trim($producto['nombre_propuesto'] ?? '')
                                ?: trim($producto['nombre'] ?? '')
                                ?: trim($producto['descripcion_proveedor'] ?? '')
                                ?: __('Unnamed material');

                            $model      = $producto['modelo'] ?? null;
                            $color      = $producto['color'] ?? null;
                            $dimensions = $producto['dimensiones'] ?? null;

                            $keywords = $producto['keywords'] ?? [];
                            if (!empty($producto['keyword'])) {
                                $kw = strtolower(trim($producto['keyword']));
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

                            $material = $materialQuery->first();

                            if ($material) {
                                $updateData = [];

                                if (!empty(trim($producto['descripcion_material'] ?? ''))) {
                                    $updateData['description'] = $producto['descripcion_material'];
                                }
                                if (!empty(trim($producto['unidad'] ?? ''))) {
                                    $updateData['unit'] = $producto['unidad'];
                                }
                                if (!empty($keywords)) {
                                    $updateData['tags'] = json_encode($keywords);
                                }

                                if (!empty($updateData)) {
                                    $material->update($updateData);
                                }

                                $materialId = $material->id;
                                $summary['materials_linked']++;
                            } else {
                                $material = Material::create([
                                    'name'        => $materialName,
                                    'model'       => $model,
                                    'description' => $producto['descripcion_material'] ?? null,
                                    'color'       => $color,
                                    'dimensions'  => $dimensions,
                                    'unit'        => $producto['unidad'] ?? 'ud',
                                    'tags'        => !empty($keywords) ? json_encode($keywords) : null,
                                ]);

                                $materialId = $material->id;
                                $summary['materials_created']++;
                            }
                        }

                        if (!$materialId) {
                            continue;
                        }

                        ProviderMaterial::create([
                            'provider_file_id' => $providerFile->id,
                            'material_id'      => $materialId,
                            'reference'        => $producto['referencia'] ?? null,
                            'description'      => $producto['descripcion_proveedor'] ?? null,
                            'quantity'         => is_numeric($producto['cantidad'] ?? null) ? (float) $producto['cantidad'] : 1,
                            'discount'         => is_numeric($producto['descuento'] ?? null) ? (float) $producto['descuento'] : 0,
                            'price'            => is_numeric($producto['precio'] ?? null) ? (float) $producto['precio'] : 0,
                        ]);
                    }

                    $summary['files_processed']++;
                }
            });
        } catch (Exception $e) {
            Log::error('[ImportController@save] Error persisting import', [
                'session_id' => $sessionId,
                'error'      => $e->getMessage(),
                'trace'      => $e->getTraceAsString(),
            ]);

            return response()->json([
                'error'   => __('Error saving import. Please try again.'),
                'details' => $e->getMessage(),
            ], 500);
        }

        $this->deleteSessionFiles($session);
        $session->forceDelete();

        return response()->json([
            'message' => __('Import saved successfully.'),
            'summary' => $summary,
        ]);
    }

    private function mapProviderData(array $provData): array
    {
        return [
            'name'    => trim($provData['nombre'] ?? __('Unnamed provider')),
            'email'   => $provData['email'] ?? null,
            'phone'   => $provData['telefono'] ?? null,
            'address' => $provData['direccion'] ?? null,
            'website' => $provData['web'] ?? null,
            'notes'   => $provData['contacto'] ?? null,
        ];
    }

    private function deleteSessionFiles(ImportSession $session): void
    {
        $sessionId   = $session->session_id;
        $metadata    = $session->metadata ?? [];
        $importFiles = $metadata['import_files'] ?? [];

        foreach ($importFiles as $file) {
            $storedPath = $file['stored_path'] ?? null;
            if ($storedPath && Storage::disk('private')->exists($storedPath)) {
                try {
                    Storage::disk('private')->delete($storedPath);
                } catch (Exception $e) {
                    Log::warning('[ImportController] Error borrando archivo', [
                        'session_id'  => $sessionId,
                        'stored_path' => $storedPath,
                        'error'       => $e->getMessage(),
                    ]);
                }
            }
        }

        $importDir = "imports/{$sessionId}";
        try {
            if (Storage::disk('private')->exists($importDir)) {
                Storage::disk('private')->deleteDirectory($importDir);
            }
        } catch (Exception $e) {
            Log::warning('[ImportController] Error borrando directorio de imports', [
                'session_id' => $sessionId,
                'dir'        => $importDir,
                'error'      => $e->getMessage(),
            ]);
        }

        $tempDir = "import_temp/{$sessionId}";
        try {
            if (Storage::disk('local')->exists($tempDir)) {
                Storage::disk('local')->deleteDirectory($tempDir);
            }
        } catch (Exception $e) {
            Log::warning('[ImportController] Error borrando directorio temporal', [
                'session_id' => $sessionId,
                'dir'        => $tempDir,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    public function processMessage(Request $request)
    {
        set_time_limit(300);

        $user = Auth::user();
        if (!$user) {
            return response()->json(['error' => 'No autenticado'], 401);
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
                'error'          => 'Debes escribir un mensaje o adjuntar un fichero.',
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
                    'error'          => 'Tipo de fichero no permitido. Se admiten: PDF, Excel, CSV.',
                    'message_status' => 'invalid_file_type',
                ], 422);
            }

            $estimatedSize = (int) (strlen($validated['data']) * 0.75);
            $maxBytes      = 10 * 1024 * 1024;
            if ($estimatedSize > $maxBytes) {
                return response()->json([
                    'error'          => 'El fichero supera el tamaño máximo de 10 MB.',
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
            Log::error('ValerIAn: excepción al llamar a n8n', [
                'session_id' => $sessionId,
                'error'      => $e->getMessage(),
            ]);

            return response()->json([
                'error'          => 'Error inesperado al procesar el mensaje.',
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
            Log::warning('ValerIAn: respuesta de n8n sin campo output', [
                'session_id' => $sessionId,
                'response'   => $responseData,
            ]);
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

        $metadata    = $session->metadata ?? [];
        $importFiles = $metadata['import_files'] ?? [];
        $fileEntry   = collect($importFiles)->firstWhere('index', (int) $fileIndex);

        if (!$fileEntry) {
            abort(404, __('File not found.'));
        }

        if (empty($fileEntry['stored_path'])) {
            abort(404, __('File not available. The original document could not be stored.'));
        }

        $storedPath = $fileEntry['stored_path'];

        if (!Storage::disk('private')->exists($storedPath)) {
            Log::error('[ImportController@previewFile] File not found in private storage', [
                'session_id'  => $sessionId,
                'file_index'  => $fileIndex,
                'stored_path' => $storedPath,
            ]);
            abort(404, __('File not found in storage.'));
        }

        $fileName     = $fileEntry['file_name'] ?? basename($storedPath);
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

    public function destroy($sessionId)
    {
        $session = Auth::user()->importSessions()
            ->where('session_id', $sessionId)
            ->firstOrFail();

        $this->deleteSessionFiles($session);
        $session->forceDelete();

        return back();
    }
}
