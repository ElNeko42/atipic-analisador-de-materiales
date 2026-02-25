<?php

namespace App\Services;

use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class N8nService
{
    /**
     * Send a message to the N8N chat webhook.
     *
     * @param string $message The user's message.
     * @param string|null $sessionId Optional session ID for conversation continuity.
     * @return array The response from n8n.
     * @throws \Exception
     */
    public function sendChatMessage(string $message, ?string $sessionId = null): array
    {
        $url = config('services.n8n.chat_webhook');

        if (!$url) {
            Log::warning('N8N Chat Webhook URL not configured in services.n8n.chat_webhook');
            throw new Exception('N8N Chat configuration missing.');
        }

        try {
            $response = Http::timeout(30)->post($url, [
                'message' => $message,
                'sessionId' => $sessionId,
                'timestamp' => now()->toIso8601String(),
            ]);

            if ($response->successful()) {
                return $response->json() ?? ['message' => 'Message sent successfully'];
            }

            Log::error('N8N Chat API Error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new Exception('Error communicating with AI service.');
        } catch (Exception $e) {
            Log::error('N8N Service Exception', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Send a file and optional message to the N8N import webhook.
     *
     * @param UploadedFile $file The file to be processed.
     * @param string|null $message Optional message describing the file.
     * @return array The response from n8n.
     * @throws \Exception
     */
    public function sendImportData(UploadedFile $file, ?string $message = null): array
    {
        $url = config('services.n8n.import_webhook');

        if (!$url) {
            throw new Exception('N8N Import configuration missing.');
        }

        try {
            $response = Http::timeout(60)
                ->attach(
                    'file',
                    file_get_contents($file->getRealPath()),
                    $file->getClientOriginalName()
                )
                ->post($url, [
                    'message' => $message ?? '',
                    'timestamp' => now()->toIso8601String(),
                ]);

            if ($response->successful()) {
                return $response->json() ?? ['message' => 'File processed successfully'];
            }

            Log::error('N8N Import API Error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new Exception('Error processing file with AI service.');
        } catch (Exception $e) {
            Log::error('N8N Import Exception', ['error' => $e->getMessage()]);
            throw $e;
        }
    }
}
