<?php

namespace App\Http\Controllers;

use App\Services\N8nService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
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
    public function index()
    {
        return Inertia::render('Chat');
    }

    /**
     * Handle incoming chat messages.
     */
    public function send(Request $request)
    {
        $request->validate([
            'message' => 'required|string',
            'sessionId' => 'nullable|string',
        ]);

        try {
            // Here we assume n8n returns a JSON with the AI response
            $response = $this->n8nService->sendChatMessage(
                $request->input('message'),
                $request->input('sessionId')
            );

            return response()->json($response);
        } catch (Exception $e) {
            Log::error('Chat controller error: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to process message'], 500);
        }
    }
}
