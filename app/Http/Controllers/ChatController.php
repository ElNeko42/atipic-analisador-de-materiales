<?php

namespace App\Http\Controllers;

use App\Models\ChatSession;
use App\Models\ChatMessage;
use App\Services\N8nService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;

class ChatController extends Controller
{
    protected $n8nService;

    public function __construct(N8nService $n8nService)
    {
        $this->n8nService = $n8nService;
    }

    /**
     * Display the chat interface.
     */
    public function index($sessionId = null)
    {
        $user = Auth::user();

        // Get all user sessions ordered by pinned first, then latest activity
        $sessions = $user->chatSessions()
            ->withMax('messages as latest_message_at', 'created_at')
            ->orderBy('is_pinned', 'desc')
            ->orderByRaw('COALESCE(latest_message_at, updated_at) DESC')
            ->get();

        $messages = [];

        if ($sessionId) {
            $currentSession = $user->chatSessions()->where('session_id', $sessionId)->first();

            if ($currentSession) {
                // Load messages for this session
                $dbMessages = $currentSession->messages()
                    ->orderBy('created_at', 'asc')
                    ->get();

                $messages = $dbMessages->map(function ($msg) {
                    $content = '';
                    $isUser = false;

                    // Parse message content based on structure
                    if (is_array($msg->message)) {
                        $type = $msg->message['type'] ?? 'unknown';

                        if ($type === 'human') {
                            $isUser = true;
                            $content = trim($msg->message['content'] ?? '');
                        } else if ($type === 'ai') {
                            $isUser = false;
                            // Try to extract the actual output text from nested JSON string if present
                            $rawContent = $msg->message['content'] ?? '';

                            // Check if content is a JSON string (double encoded)
                            if (is_string($rawContent) && (str_starts_with($rawContent, '{') || str_starts_with($rawContent, '['))) {
                                try {
                                    $parsed = json_decode($rawContent, true);
                                    // Handle deeply nested output structure from data example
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
                        'metadata' => $msg->metadata
                    ];
                });
            }
        }

        return Inertia::render('Chat', [
            'sessions' => $sessions,
            'currentSessionId' => $sessionId,
            'initialMessages' => $messages,
            'agent' => [
                'name' => 'ValerIAn',
                'description' => 'analista de precios',
                'avatar' => 'https://ui-avatars.com/api/?name=ValerIAn',
                'welcome_message' => 'Hola. Soy <b>ValerIAn</b>, tu asistente premium de Atipic. Mi función principal es optimizar tu cadena de suministro localizando los mejores precios y proveedores en nuestra base de datos. ¿En qué comparativa de productos puedo ayudarte hoy?',
            ],
        ]);
    }

    /**
     * Handle incoming chat messages.
     */
    public function send(Request $request)
    {
        $request->validate([
            'message' => 'required|string',
            'sessionId' => 'required|string',
        ]);

        $sessionId = $request->input('sessionId');
        $messageText = $request->input('message');
        $user = Auth::user();

        // 1. Ensure ChatSession exists or create it
        $session = ChatSession::firstOrCreate(
            ['session_id' => $sessionId],
            [
                'user_id' => $user->id,
                'title' => Str::limit($messageText, 30) // Initial title from first message
            ]
        );

        // Update timestamp for sorting
        $session->touch();

        try {
            // 2. Send to N8N
            $n8nResponse = $this->n8nService->sendChatMessage(
                $messageText,
                $sessionId
            );

            return response()->json($n8nResponse);
        } catch (Exception $e) {
            Log::error('Chat controller error: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to process message'], 500);
        }
    }

    /**
     * Update session title.
     */
    public function update(Request $request, $sessionId)
    {
        $request->validate([
            'title' => 'required|string|max:255',
        ]);

        $session = Auth::user()->chatSessions()
            ->where('session_id', $sessionId)
            ->firstOrFail();

        $session->update([
            'title' => $request->title
        ]);

        return back();
    }

    /**
     * Pin/Unpin session.
     */
    public function pin($sessionId)
    {
        $session = Auth::user()->chatSessions()
            ->where('session_id', $sessionId)
            ->firstOrFail();

        $session->update([
            'is_pinned' => !$session->is_pinned
        ]);

        return back();
    }

    /**
     * Soft delete session.
     */
    public function destroy($sessionId)
    {
        $session = Auth::user()->chatSessions()
            ->where('session_id', $sessionId)
            ->firstOrFail();

        $session->delete();

        return back();
    }
}
