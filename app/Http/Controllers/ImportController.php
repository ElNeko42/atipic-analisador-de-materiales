<?php

namespace App\Http\Controllers;

use App\Http\Requests\Import\SaveImportRequest;
use App\Jobs\ProcessImportSave;
use App\Jobs\ProcessImportSessionFile;
use App\Models\ImportSession;
use App\Models\ImportSessionFile;
use App\Models\Material;
use App\Models\Provider;
use App\Services\N8nService;
use Closure;
use Exception;
use Illuminate\Bus\Batch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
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
            ->where('status', '!=', 'saved')
            ->whereHas('files')
            ->withCount('files')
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
                $initialProgress = [
                    'status'       => $currentSession->status,
                    'import_files' => $this->serializeFiles($currentSession->files),
                    'total_files'  => $currentSession->files->count(),
                ];

                if (in_array($currentSession->status, ['completed', 'completed_with_errors', 'error'])) {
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
        $status   = $session->status ?? 'pending';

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

        if (empty($fileEntry->file_path)) {
            abort(404, __('File not available. The original document could not be stored.'));
        }

        if (!Storage::disk('private')->exists($fileEntry->file_path)) {
            abort(404, __('File not found in storage.'));
        }

        $absolutePath = Storage::disk('private')->path($fileEntry->file_path);
        $mimeType     = Storage::disk('private')->mimeType($fileEntry->file_path) ?: 'application/octet-stream';
        $fileName     = $fileEntry->file_name ?: basename($fileEntry->file_path);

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
                'required',
                'file',
                'max:10240',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (!$value instanceof UploadedFile) {
                        $fail(__('Invalid file.'));
                        return;
                    }

                    $extension = strtolower($value->getClientOriginalExtension());
                    $allowed   = ProcessImportSessionFile::ALLOWED_MIMES;

                    if (!isset($allowed[$extension])) {
                        $fail(__('Extension .:ext is not allowed.', ['ext' => $extension]));
                        return;
                    }

                    $detected = mime_content_type($value->getRealPath());

                    if ($detected === false || !in_array($detected, $allowed[$extension], true)) {
                        $fail(__('The file content does not match its .:ext extension.', ['ext' => $extension]));
                    }
                },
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

        $title = count($fileNames) === 1
            ? pathinfo($fileNames[0], PATHINFO_FILENAME)
            : pathinfo($fileNames[0], PATHINFO_FILENAME) . ' +' . (count($fileNames) - 1);

        $importSession = ImportSession::firstOrCreate(
            ['session_id' => $sessionId],
            [
                'user_id' => $user->id,
                'title'   => Str::limit($title, 80),
                'status'  => 'pending',
            ]
        );
        $importSession->touch();

        $batch = $this->createImportBatch(
            $importSession,
            config('services.n8n.import_webhook'),
            $tempDir,
            $fileNames
        );

        return response()->json([
            'session_id' => $sessionId,
            'batch_id'   => $batch->id,
            'total'      => count($fileNames),
        ]);
    }

    private function createImportBatch(ImportSession $importSession, string $webhookUrl, string $tempDir, array $fileNames)
    {
        $jobs = [];

        $existingByName = $importSession->files()
            ->whereIn('file_name', $fileNames)
            ->get()
            ->keyBy('file_name');

        $nextIndex = ((int) $importSession->files()->max('index')) + 1;

        foreach ($fileNames as $fileName) {
            $file = $existingByName->get($fileName);

            if ($file) {
                $file->update([
                    'status'       => 'pending',
                    'attempt'      => 0,
                    'max_attempts' => null,
                    'error'        => null,
                    'file_path'    => '',
                ]);
            } else {
                $file = ImportSessionFile::create([
                    'import_session_id' => $importSession->id,
                    'index'             => $nextIndex++,
                    'file_name'         => $fileName,
                    'status'            => 'pending',
                    'file_path'         => '',
                ]);
            }

            $jobs[] = new ProcessImportSessionFile(
                $file,
                $webhookUrl,
                $tempDir
            );
        }

        $batch = Bus::batch($jobs)
            ->name("import_session_{$importSession->session_id}")
            ->allowFailures()
            ->onQueue('import-session')
            ->catch(function (Batch $batch, \Throwable $e) use ($importSession) {
                Log::warning('[ImportController] Job failed in batch', [
                    'session_id' => $importSession->session_id,
                    'error' => $e->getMessage(),
                    'failed_jobs' => $batch->failedJobs,
                ]);
            })
            ->finally(function (Batch $batch) use ($importSession) {
                if ($batch->cancelled()) {
                    $importSession->update(['status' => 'cancelled']);
                    return;
                }
                $this->resolveSessionFinalStatus($importSession);
            })
            ->dispatch();

        $importSession->update(['status' => 'processing']);

        return $batch;
    }

    public function resolveSessionFinalStatus(ImportSession $importSession): void
    {
        $importSession->refresh();
        $files = $importSession->files()->get(['status']);

        if ($files->isEmpty()) {
            return;
        }

        $hasNonTerminal = $files->contains(fn($f) => !in_array($f->status, ['completed', 'error']));
        if ($hasNonTerminal) {
            return;
        }

        $hasError     = $files->contains(fn($f) => $f->status === 'error');
        $hasCompleted = $files->contains(fn($f) => $f->status === 'completed');

        $newStatus = match (true) {
            $hasError && $hasCompleted => 'completed_with_errors',
            $hasError                  => 'error',
            $hasCompleted              => 'completed',
            default                    => 'error',
        };

        $importSession->update(['status' => $newStatus]);
    }

    public function removeFile(string $sessionId, int $fileIndex): JsonResponse
    {
        $session = ImportSession::where('session_id', $sessionId)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        $file = $session->files()->where('index', $fileIndex)->firstOrFail();
        $file->delete();

        // If no files remain, delete the session entirely
        $remaining = $session->files()->get();
        if ($remaining->isEmpty()) {
            $session->delete();
            return response()->json(['message' => 'File removed.', 'session_deleted' => true]);
        }

        // Recalculate session status based on remaining files
        if ($remaining->every(fn($f) => in_array($f->status, ['completed', 'error']))) {
            $hasError = $remaining->contains(fn($f) => $f->status === 'error');
            $session->update(['status' => $hasError ? 'completed_with_errors' : 'completed']);
        }

        return response()->json(['message' => 'File removed.', 'session_deleted' => false]);
    }

    public function reanalyzeFile(string $sessionId, int $fileIndex): JsonResponse
    {
        $session = ImportSession::where('session_id', $sessionId)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        $file = $session->files()->where('index', $fileIndex)->firstOrFail();

        if (!$file->file_path || !Storage::disk('private')->exists($file->file_path)) {
            return response()->json(['error' => __('File not available for re-analysis.')], 422);
        }

        $tempDir  = "import_temp/{$sessionId}";
        $tempPath = "{$tempDir}/{$file->file_name}";

        $content = Storage::disk('private')->get($file->file_path);
        Storage::disk('local')->put($tempPath, $content);

        $file->update([
            'status'       => 'pending',
            'attempt'      => 0,
            'max_attempts' => null,
            'error'        => null,
            'provider'     => null,
            'materials'    => null,
        ]);

        $session->update(['status' => 'processing']);

        ProcessImportSessionFile::dispatch(
            $file,
            config('services.n8n.import_webhook'),
            $tempDir
        )->onQueue('import-session');

        return response()->json(['message' => 'Re-analysis queued.']);
    }

    public function saveDraft(Request $request, string $sessionId): JsonResponse
    {
        $session = ImportSession::where('session_id', $sessionId)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        $results = $request->validate(['results' => 'required|array'])['results'];

        foreach ($results as $result) {
            $importSessionFileId = $result['metadata']['importSessionFileId'] ?? null;
            if (!$importSessionFileId) continue;

            $file = $session->files()->find($importSessionFileId);
            if (!$file) continue;

            $file->update([
                'provider'  => $result['provider'] ?? [],
                'materials' => $result['materials'] ?? [],
            ]);
        }

        return response()->json(['message' => __('Draft saved.')]);
    }

    public function save(SaveImportRequest $request, string $sessionId): JsonResponse
    {
        $session = ImportSession::where('session_id', $sessionId)->firstOrFail();
        $results = $request->validated()['results'];

        $session->update(['status' => 'saving']);

        ProcessImportSave::dispatch($session, $results)
            ->onQueue('import-session');

        return response()->json([
            'message'    => __('Import queued for saving.'),
            'session_id' => $sessionId,
        ], 202);
    }

    public function saveStatus(string $sessionId): JsonResponse
    {
        $session  = ImportSession::where('session_id', $sessionId)->firstOrFail();
        $status   = $session->status ?? 'saving';

        return match ($status) {
            'saved' => response()->json([
                'status'  => 'saved',
                'summary' => $session->summary ?? [],
            ]),

            'save_error' => response()->json([
                'status' => 'save_error',
                'error'  => $session->error ?? __('Unknown error.'),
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
            ->when(
                $providerId,
                fn($q) =>
                $q->whereHas(
                    'providerMaterials',
                    fn($q2) =>
                    $q2->whereHas('providerFile', fn($q3) => $q3->where('provider_id', $providerId))
                )
            )
            ->where(
                fn($q) =>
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
            ->where(
                fn($q) =>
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
            'message'    => 'required|string|max:5000',
        ]);

        $sessionId   = $validated['session_id'];
        $messageText = $validated['message'];

        $session = ImportSession::firstOrCreate(
            ['session_id' => $sessionId],
            [
                'user_id' => $user->id,
                'title'   => Str::limit($messageText ?: __('New Import'), 80),
                'status'  => 'pending',
            ]
        );
        $session->touch();

        try {
            $responseData = $this->n8nService->sendImportMessage([
                'sessionId'       => $sessionId,
                'importSessionId' => $session->id,
                'userId'          => $user->id,
                'message'         => $messageText,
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
            'file_path'       => $f->file_path,
            'created_at'      => $f->created_at?->toIso8601String(),
            'updated_at'      => $f->updated_at?->toIso8601String(),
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
                'metadata'           => ['fileName' => $file->file_name, 'importSessionFileId' => $file->id],
                '_file_index'        => $file->index,
                '_file_path'         => $file->file_path,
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
            if ($file->file_path && Storage::disk('private')->exists($file->file_path)) {
                try {
                    Storage::disk('private')->delete($file->file_path);
                } catch (Exception) {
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
            } catch (Exception) {
            }
        }
    }
}
