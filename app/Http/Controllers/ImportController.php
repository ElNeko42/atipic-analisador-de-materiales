<?php

namespace App\Http\Controllers;

use App\Http\Requests\Import\SaveImportRequest;
use App\Jobs\ProcessImportBatch;
use App\Jobs\ProcessImportSave;
use App\Models\ImportSession;
use App\Models\Material;
use App\Models\Provider;
use App\Models\ProviderFile;
use App\Models\ProviderMaterial;
use App\Services\N8nService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class ImportController extends Controller
{
    public function __construct(protected N8nService $n8nService) {}

    public function index($sessionId = null)
    {
        $user = Auth::user();

        $sessions = ImportSession::where('user_id', $user->id)
            ->whereNull('deleted_at')
            ->orderByDesc('updated_at')
            ->get();

        $initialProgress = null;
        $initialResults  = [];

        if ($sessionId) {
            $currentSession = ImportSession::with('files')
                ->where('user_id', $user->id)
                ->where('session_id', $sessionId)
                ->first();

            if ($currentSession) {
                $metadata = $currentSession->metadata ?? [];
                $status   = $metadata['status'] ?? null;

                $initialProgress = [
                    'status'       => $status,
                    'import_files' => $this->serializeFiles($currentSession->files),
                    'total_files'  => $currentSession->files->count(),
                ];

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

    public function progress($sessionId): JsonResponse
    {
        $session  = ImportSession::with('files')->where('session_id', $sessionId)->firstOrFail();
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

    public function previewFile($sessionId, $fileIndex)
    {
        $session   = ImportSession::where('session_id', $sessionId)->firstOrFail();
        $fileEntry = $session->files()->where('index', (int) $fileIndex)->first();

        if (!$fileEntry) {
            abort(404, __('File not found.'));
        }

        if (empty($fileEntry->stored_path)) {
            abort(404, __('File not available. The original document could not be stored.'));
        }

        if (!Storage::disk('private')->exists($fileEntry->stored_path)) {
            abort(404, __('File not found in storage.'));
        }

        $absolutePath = Storage::disk('private')->path($fileEntry->stored_path);
        $mimeType     = Storage::disk('private')->mimeType($fileEntry->stored_path) ?: 'application/octet-stream';
        $fileName     = $fileEntry->file_name ?: basename($fileEntry->stored_path);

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


    public function process(Request $request): JsonResponse
    {
        $request->validate([
            'session_id' => 'required|string|max:255',
            'files'      => 'required|array|min:1|max:50',
            'files.*'    => [
                'required', 'file', 'max:10240',
                'mimetypes:application/pdf,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,application/zip,application/octet-stream,text/csv,text/plain',
                'extensions:pdf,xlsx,xls,csv',
            ],
        ]);

        $user      = Auth::user();
        $sessionId = $request->input('session_id');
        $tempDir   = "import_temp/{$sessionId}";
        $fileNames = [];

        foreach ($request->file('files') as $file) {
            $fileName = $file->getClientOriginalName();

            if (Storage::disk('local')->putFileAs($tempDir, $file, $fileName) === false) {
                return response()->json([
                    'error' => __('Could not save the file ":file". Check storage permissions.', ['file' => $fileName]),
                ], 500);
            }

            if (!Storage::disk('local')->exists("{$tempDir}/{$fileName}")) {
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

        $batch = ProcessImportBatch::dispatch(
            importSession: $importSession,
            webhookUrl: config('services.n8n.import_webhook'),
            tempDir: $tempDir,
            fileNames: $fileNames,
        );

        return response()->json([
            'session_id' => $sessionId,
            'batch_id'   => $batch->id,
            'total'      => count($fileNames),
        ]);
    }


    public function save(SaveImportRequest $request, string $sessionId): JsonResponse
    {
        $session = ImportSession::where('session_id', $sessionId)->firstOrFail();
        $results = $request->validated()['results'];

        $this->setSessionStatus($session, 'saving');

        ProcessImportSave::dispatch($session, $results)
            ->onQueue('import-processing');

        return response()->json([
            'message'    => __('Import queued for saving.'),
            'session_id' => $sessionId,
        ], 202);
    }


    public function saveStatus(string $sessionId): JsonResponse
    {
        $session  = ImportSession::where('session_id', $sessionId)->firstOrFail();
        $metadata = $session->metadata ?? [];
        $status   = $metadata['status'] ?? 'saving';

        return match ($status) {
            'saved' => response()->json([
                'status'  => 'saved',
                'summary' => $metadata['save_summary'] ?? [],
            ]),

            'save_error' => response()->json([
                'status' => 'save_error',
                'error'  => $metadata['save_error'] ?? __('Unknown error.'),
            ], 500),

            default => response()->json(['status' => $status]),
        };
    }


    public function searchMaterials(Request $request): JsonResponse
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
            ->when($providerId, fn($q) =>
                $q->whereHas('providerMaterials', fn($q2) =>
                    $q2->whereHas('providerFile', fn($q3) => $q3->where('provider_id', $providerId))
                )
            )
            ->where(fn($q) =>
                $q->whereLike('name', "%{$query}%")
                  ->orWhereLike('model', "%{$query}%")
                  ->orWhereLike('description', "%{$query}%")
            )
            ->select('id', 'name', 'model', 'description', 'unit', 'color', 'dimensions')
            ->orderBy('name')
            ->limit($limit)
            ->get();

        return response()->json(['materials' => $materials]);
    }

    public function searchProviders(Request $request): JsonResponse
    {
        $request->validate([
            'q'     => 'required|string|min:2|max:255',
            'limit' => 'nullable|integer|min:1|max:50',
        ]);

        $query = $request->input('q');
        $limit = $request->input('limit', 10);

        $providers = Provider::query()
            ->where(fn($q) =>
                $q->whereLike('name', "%{$query}%")
                  ->orWhereLike('nif', "%{$query}%")
                  ->orWhereLike('email', "%{$query}%")
            )
            ->select('id', 'name', 'nif', 'email', 'phone', 'address', 'website', 'notes')
            ->orderBy('name')
            ->limit($limit)
            ->get();

        return response()->json(['providers' => $providers]);
    }


    public function processMessage(Request $request): JsonResponse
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

            if ((int) (strlen($validated['data']) * 0.75) > 10 * 1024 * 1024) {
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

        try {
            $responseData = $this->n8nService->sendImportMessage([
                'sessionId'       => $sessionId,
                'importSessionId' => $session->id,
                'userId'          => $user->id,
                'message'         => $messageText,
                'data'            => $validated['data'] ?? null,
                'fileName'        => $validated['file_name'] ?? null,
                'mimeType'        => $validated['mime_type'] ?? null,
            ]);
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
            ?? __('The assistant has processed your request but returned no response.');

        return response()->json([
            'output'            => $output,
            'session_id'        => $sessionId,
            'import_session_id' => $session->id,
            'message_status'    => 'ok',
        ]);
    }


    public function destroy($sessionId)
    {
        $session = ImportSession::where('session_id', $sessionId)->firstOrFail();

        $this->deleteSessionFiles($session);
        $session->forceDelete();

        return response()->noContent();
    }

    private function setSessionStatus(ImportSession $session, string $status): void
    {
        $metadata           = $session->metadata ?? [];
        $metadata['status'] = $status;
        $session->update(['metadata' => $metadata]);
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
            $nif && trim($nif) !== ''
                ? strtoupper(preg_replace('/\s+/', '', trim($nif)))
                : null;

        $nifs  = [];
        $names = [];
        foreach ($results as $r) {
            $prov = $r['extracted_provider'] ?? [];
            $nif  = $cleanNif($prov['nif'] ?? null);
            $name = trim($prov['name'] ?? '');
            if ($nif)  $nifs[]  = $nif;
            if ($name) $names[] = $name;
        }

        $dbProviders = Provider::query()
            ->when(!empty($nifs),  fn($q) => $q->orWhereIn('nif', $nifs))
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

            // ¿Ya existe en DB?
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
                if ($nif)  $seenByNif[$nif]  = $idx;
                if ($norm) $seenByName[$norm] = $idx;
            }
        }
        unset($r);

        return $results;
    }

    private function deleteSessionFiles(ImportSession $session): void
    {
        $sessionId = $session->session_id;

        foreach ($session->files as $file) {
            if ($file->stored_path && Storage::disk('private')->exists($file->stored_path)) {
                try {
                    Storage::disk('private')->delete($file->stored_path);
                } catch (Exception) {
                    // Non-fatal.
                }
            }
        }

        foreach ([
            ['private', "imports/{$sessionId}"],
            ['local',   "import_temp/{$sessionId}"],
        ] as [$disk, $dir]) {
            try {
                if (Storage::disk($disk)->exists($dir)) {
                    Storage::disk($disk)->deleteDirectory($dir);
                }
            } catch (Exception) {
            }
        }
    }
}
