<?php

namespace App\Http\Controllers;

use App\Models\ChatSession;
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
     * Muestra la interfaz de chat.
     */
    public function index($sessionId = null)
    {
        $user = Auth::user();

        // Obtiene todas las sesiones del usuario ordenadas por fijadas primero, luego por la última actividad
        $sessions = $user->chatSessions()
            ->withMax('messages as latest_message_at', 'created_at')
            ->orderBy('is_pinned', 'desc')
            ->orderByRaw('COALESCE((SELECT MAX(created_at) FROM chat_messages WHERE chat_messages.session_id = chat_sessions.session_id), updated_at) DESC')
            ->get();

        $messages = [];

        if ($sessionId) {
            $currentSession = $user->chatSessions()->where('session_id', $sessionId)->first();

            if ($currentSession) {
                // Carga los mensajes de esta sesión
                $dbMessages = $currentSession->messages()
                    ->orderBy('created_at', 'asc')
                    ->get();

                $messages = $dbMessages->map(function ($msg) {
                    $content = '';
                    $isUser = false;

                    // Analiza el contenido del mensaje según su estructura
                    if (is_array($msg->message)) {
                        $type = $msg->message['type'] ?? 'unknown';

                        if ($type === 'human') {
                            $isUser = true;
                            $content = trim($msg->message['content'] ?? '');
                        } else if ($type === 'ai') {
                            $isUser = false;
                            // Intenta extraer el texto de salida real de una cadena JSON anidada si está presente
                            $rawContent = $msg->message['content'] ?? '';

                            // Verifica si el contenido es una cadena JSON (doblemente codificada)
                            if (is_string($rawContent) && (str_starts_with($rawContent, '{') || str_starts_with($rawContent, '['))) {
                                try {
                                    $parsed = json_decode($rawContent, true);
                                    // Maneja la estructura de salida profundamente anidada del ejemplo de datos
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
     * Maneja los mensajes de chat entrantes.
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

        // 1. Asegura que la sesión de chat exista o créala
        $session = ChatSession::firstOrCreate(
            ['session_id' => $sessionId],
            [
                'user_id' => $user->id,
                'title' => Str::limit($messageText, 30)
            ]
        );

        // Actualiza la marca de tiempo para la clasificación
        $session->touch();

        try {
            // 2. Enviar a N8N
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
     * Actualiza el título de la sesión.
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
     * Fija/Desfija la sesión.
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
     * Elimina la sesión.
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
