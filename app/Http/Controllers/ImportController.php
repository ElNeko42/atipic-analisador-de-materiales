<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessImportBatch;
use App\Models\ImportSession;
use App\Services\N8nService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
                            $initialResults[] = $file['n8n_result'];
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
            'agent' => [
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
        $batch = ProcessImportBatch::dispatch(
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
            ->where('session_id', $sessionId)
            ->firstOrFail();

        $metadata    = $session->metadata ?? [];
        $status      = $metadata['status'] ?? 'pending';
        $importFiles = $metadata['import_files'] ?? [];

        $results = [];
        if (in_array($status, ['completed', 'completed_with_errors'])) {
            foreach ($importFiles as $file) {
                if (isset($file['n8n_result'])) {
                    $results[] = $file['n8n_result'];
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

    public function destroy($sessionId)
    {
        $session = Auth::user()->importSessions()
            ->where('session_id', $sessionId)
            ->firstOrFail();

        $session->delete();

        return back();
    }
}
