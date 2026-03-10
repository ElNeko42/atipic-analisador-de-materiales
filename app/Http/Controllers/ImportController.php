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
                        'id' => $msg->id,
                        'text' => $content,
                        'isUser' => $isUser,
                        'timestamp' => $msg->created_at,
                        'metadata' => $msg->metadata,
                    ];
                });
            }
        }

        return Inertia::render('Import', [
            'sessions' => $sessions,
            'currentSessionId' => $sessionId,
            'initialMessages' => $messages,
            'agent' => [
                'name' => 'ValerIAn',
                'description' => __('File importer'),
                'avatar' => asset('images/valerian-avatar.png'),
                'welcome_message' => __('Hello! I am the import assistant. Upload an Excel or PDF file and I will help you process suppliers and materials.'),
            ],
        ]);
    }

    /**
     * Maneja el envío de un archivo de importación y/o mensaje de conversación.
     */
    public function send(Request $request)
    {
        $request->validate([
            'file' => 'nullable|file|mimes:xlsx,xls,pdf|max:10240',
            'message' => 'nullable|string',
            'sessionId' => 'required|string',
        ]);

        $sessionId = $request->input('sessionId');
        $messageText = $request->input('message', '');
        $user = Auth::user();

        $session = ImportSession::firstOrCreate(
            ['session_id' => $sessionId],
            [
                'user_id' => $user->id,
                'title' => Str::limit($messageText ?: __('New Import'), 30),
            ]
        );

        $session->touch();

        try {
            if ($request->hasFile('file')) {
                $n8nResponse = $this->n8nService->sendImportData(
                    $request->file('file'),
                    $messageText,
                    $sessionId
                );

                if (!empty($n8nResponse['title'])) {
                    $session->update(['title' => Str::limit($n8nResponse['title'], 50)]);
                }

                return response()->json($n8nResponse);
            }

            // Mensaje de texto sin archivo (conversación de seguimiento)
            $n8nResponse = $this->n8nService->sendImportData(
                null,
                $messageText,
                $sessionId
            );

            return response()->json($n8nResponse);
        } catch (Exception $e) {
            Log::error('Import processing error: ' . $e->getMessage());
            return response()->json(['error' => __('Failed to process files with AI service.')], 500);
        }
    }

    /**
     * Elimina la sesión de importación.
     */
    public function destroy($sessionId)
    {
        $session = Auth::user()->importSessions()
            ->where('session_id', $sessionId)
            ->firstOrFail();

        $session->delete();

        return back();
    }
}
