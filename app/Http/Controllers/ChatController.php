<?php

namespace App\Http\Controllers;

use App\Models\ChatSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;

class ChatController extends Controller
{
    public function index($sessionId = null)
    {
        $user = Auth::user();

        $sessions = $user->chatSessions()
            ->orderBy('is_pinned', 'desc')
            ->orderByRaw('COALESCE((SELECT MAX(created_at) FROM chat_messages WHERE chat_messages.session_id = chat_sessions.session_id), updated_at) DESC')
            ->get();

        $messages = [];

        if ($sessionId) {
            $currentSession = $user->chatSessions()->where('session_id', $sessionId)->first();

            if ($currentSession) {
                $dbMessages = $currentSession->messages()
                    ->orderBy('created_at', 'asc')
                    ->get();

                // DEBUG — borrar después de confirmar
                Log::info('RAW chat_messages', $dbMessages->map(fn($m) => [
                    'type'    => $m->message['type'] ?? '??',
                    'content' => substr(json_encode($m->message['content'] ?? null), 0, 120),
                    'keys'    => array_keys($m->message ?? []),
                ])->toArray());

                $messages = $dbMessages
                    ->map(fn($msg) => $this->parseDbMessage($msg))
                    ->filter()
                    ->values();
            }
        }

        return Inertia::render('Chat', [
            'sessions'         => $sessions,
            'currentSessionId' => $sessionId,
            'initialMessages'  => $messages,
            'agent'            => [
                'name'            => 'ValerIAn',
                'description'     => __('Price analyst'),
                'avatar'          => asset('images/valerian-avatar.png'),
                'welcome_message' => __('Hello! I am ValerIAn, your premium Atipic assistant. My main function is to optimize your supply chain by finding the best prices and suppliers in our database. How can I help you with your product comparison today?'),
            ],
        ]);
    }


    private function parseDbMessage($msg): ?array
    {
        if (!is_array($msg->message)) {
            return null;
        }

        $type = $msg->message['type'] ?? '';

        if (!in_array($type, ['human', 'ai'])) {
            return null;
        }

        $rawContent = $msg->message['content'] ?? '';

        if ($type === 'human') {
            if (is_array($rawContent)) {
                $text = collect($rawContent)
                    ->where('type', 'text')
                    ->pluck('text')
                    ->implode(' ');
            } else {
                $text = is_string($rawContent) ? $rawContent : '';
            }

            $text = trim($text);
            if ($text === '') return null;

            return [
                'id'          => $msg->id,
                'role'        => 'user',
                'content'     => $text,
                'timestamp'   => $msg->created_at,
                'metadata'    => ['suggestions' => []],
                'displayLines'=> [],
                'animate'     => false,
            ];
        }

        if (!is_string($rawContent) || $rawContent === '') return null;

        $text        = '';
        $suggestions = [];

        if (str_starts_with(ltrim($rawContent), '{')) {
            $parsed = json_decode($rawContent, true);

            if (is_array($parsed)) {
                if (is_string($parsed['output'] ?? null)) {
                    $text        = $parsed['output'];
                    $suggestions = $parsed['metadata']['suggestions'] ?? [];
                }
                elseif (is_array($parsed['output'] ?? null)) {
                    $text        = $parsed['output']['output'] ?? '';
                    $suggestions = $parsed['output']['metadata']['suggestions'] ?? [];
                }
            }
        } else {
            $text = $rawContent;
        }

        $text = trim($text);

        // Descartar vacíos y tool calls intermedios
        if ($text === '') return null;
        if (preg_match('/^Calling (\w+|tools)[\s:]/', $text)) return null;

        return [
            'id'          => $msg->id,
            'role'        => 'assistant',
            'content'     => $text,
            'timestamp'   => $msg->created_at,
            'metadata'    => ['suggestions' => is_array($suggestions) ? $suggestions : []],
            'displayLines'=> [],
            'animate'     => false,
        ];
    }

    public function send(Request $request)
    {
        set_time_limit(180);

        $request->validate([
            'message'   => 'required|string',
            'sessionId' => 'required|string',
        ]);

        $sessionId   = $request->input('sessionId');
        $messageText = $request->input('message');
        $user        = Auth::user();

        $session = ChatSession::firstOrCreate(
            ['session_id' => $sessionId],
            [
                'user_id' => $user->id,
                'title'   => Str::limit($messageText, 30),
            ]
        );
        $session->touch();

        $webhookUrl = config('services.n8n.chat_webhook');

        if (!$webhookUrl) {
            Log::error('ChatController: N8N_CHAT_WEBHOOK_URL no configurado.');
            return response()->json([
                'message_status' => 'error',
                'error'          => __('chat.errors.internal'),
                'error_code'     => 'WEBHOOK_NOT_CONFIGURED',
                'is_retryable'   => false,
            ], 500);
        }

        try {
            $n8nResponse = Http::timeout(120)->post($webhookUrl, [
                'sessionId' => $sessionId,
                'userId'    => $user->id,
                'chatInput' => $messageText,
            ]);

            if ($n8nResponse->failed()) {
                Log::error('ChatController: n8n respondió con error.', [
                    'session_id' => $sessionId,
                    'status'     => $n8nResponse->status(),
                    'body'       => $n8nResponse->body(),
                ]);

                return response()->json([
                    'message_status' => 'error',
                    'error'          => __('chat.errors.internal'),
                    'error_code'     => 'N8N_ERROR',
                    'is_retryable'   => true,
                ], 500);
            }
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::error('ChatController: timeout con n8n.', [
                'session_id' => $sessionId,
                'error'      => $e->getMessage(),
            ]);

            return response()->json([
                'message_status' => 'error',
                'error'          => __('chat.errors.timeout'),
                'error_code'     => 'N8N_TIMEOUT',
                'is_retryable'   => true,
            ], 504);
        }

        $data = $n8nResponse->json();
        if (is_array($data) && isset($data[0])) {
            $data = $data[0];
        }

        if (!empty($data['is_error'])) {
            $errorCode = $data['error_code'] ?? 'INTERNAL_ERROR';
            Log::warning('ChatController: error controlado desde n8n.', [
                'session_id' => $sessionId,
                'error_code' => $errorCode,
                'error_raw'  => $data['error_raw'] ?? null,
            ]);

            return response()->json([
                'message_status' => 'error',
                'error'          => __('chat.errors.' . strtolower($errorCode), [], null) ?: __('chat.errors.internal'),
                'error_code'     => $errorCode,
                'is_retryable'   => $data['is_retryable'] ?? false,
            ]);
        }

        // Estructura esperada: { output: "string", metadata: { suggestions: [] } }
        $output      = $data['output'] ?? '';
        $suggestions = $data['metadata']['suggestions'] ?? [];

        if (!is_string($output) || trim($output) === '') {
            Log::warning('ChatController: respuesta de n8n sin output.', [
                'session_id' => $sessionId,
                'data'       => $data,
            ]);

            return response()->json([
                'message_status' => 'error',
                'error'          => __('chat.errors.internal'),
                'error_code'     => 'EMPTY_OUTPUT',
                'is_retryable'   => true,
            ], 500);
        }

        return response()->json([
            'message_status' => 'ok',
            'output'         => $output,
            'metadata'       => [
                'suggestions' => is_array($suggestions) ? $suggestions : [],
            ],
        ]);
    }

    public function update(Request $request, $sessionId)
    {
        $request->validate(['title' => 'required|string|max:255']);

        Auth::user()->chatSessions()
            ->where('session_id', $sessionId)
            ->firstOrFail()
            ->update(['title' => $request->title]);

        return back();
    }

    public function pin($sessionId)
    {
        $session = Auth::user()->chatSessions()
            ->where('session_id', $sessionId)
            ->firstOrFail();

        $session->update(['is_pinned' => !$session->is_pinned]);

        return back();
    }

    public function destroy($sessionId)
    {
        Auth::user()->chatSessions()
            ->where('session_id', $sessionId)
            ->firstOrFail()
            ->delete();

        return back();
    }
}
