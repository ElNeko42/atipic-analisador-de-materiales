<?php

namespace App\Http\Controllers;

use App\Models\ImportSession;
use App\Services\N8nService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;

class ImportController extends Controller
{
    protected $n8nService;

    public function __construct(N8nService $n8nService)
    {
        $this->n8nService = $n8nService;
    }

    /**
     * Muestra la vista de importación de archivos.
     */
    public function index($sessionId = null)
    {
        $user = Auth::user();

        $sessions = $user->importSessions()
            ->whereNull('completed_at')
            ->orderByRaw('COALESCE((SELECT MAX(created_at) FROM chat_messages WHERE chat_messages.session_id = import_sessions.session_id), updated_at) DESC')
            ->get();

        $messages = [];

        if ($sessionId) {
            $currentSession = $user->importSessions()
                ->where('session_id', $sessionId)
                ->first();

            if ($currentSession) {
                $dbMessages = $currentSession->messages()
                    ->orderBy('created_at', 'asc')
                    ->get();

                $messages = $dbMessages->map(function ($msg) {
                    $content = '';
                    $isUser = false;

                    if (is_array($msg->message)) {
                        $type = $msg->message['type'] ?? 'unknown';

                        if ($type === 'human') {
                            $isUser = true;
                            $content = trim($msg->message['content'] ?? '');
                        } elseif ($type === 'ai') {
                            $isUser = false;
                            $rawContent = $msg->message['content'] ?? '';

                            if (is_string($rawContent) && (str_starts_with($rawContent, '{') || str_starts_with($rawContent, '['))) {
                                try {
                                    $parsed = json_decode($rawContent, true);
                                    $content = $parsed['output']['output'] ?? ($parsed['output'] ?? $rawContent);
                                } catch (\Exception $e) {
                                    $content = $rawContent;
                                }
                            } else {
                                $content = $rawContent;
                            }
                        }
                    }

                    return [
                        'id'        => $msg->id,
                        'text'      => $content,
                        'isUser'    => $isUser,
                        'timestamp' => $msg->created_at,
                        'metadata'  => $msg->metadata ?? null,
                    ];
                })->filter(fn($m) => $m['text'] !== '')->values();
            }
        }

        return Inertia::render('Import', [
            'sessions'         => $sessions,
            'currentSessionId' => $sessionId,
            'initialMessages'  => $messages,
            'agent' => [
                'name'            => 'ValerIAn',
                'description'     => __('File importer'),
                'avatar'          => asset('images/valerian-avatar.png'),
                'welcome_message' => __('Hello! I am the import assistant. Upload an Excel or PDF file and I will help you process suppliers and materials.'),
            ],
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
            $maxBytes      = 10 * 1024 * 1024; // 10 MB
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
