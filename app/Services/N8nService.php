<?php

namespace App\Services;

use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class N8nService
{
    /**
     * Envía un mensaje al webhook de chat de N8N.
     *
     * @param string $message El mensaje del usuario.
     * @param string|null $sessionId ID de sesión opcional para la continuidad de la conversación.
     * @return array La respuesta de n8n.
     * @throws \Exception
     */
    public function sendChatMessage(string $message, ?string $sessionId = null): array
    {
        $url = config('services.n8n.chat_webhook');

        if (!$url) {
            Log::channel('n8n')->warning('N8N Chat Webhook URL not configured in services.n8n.chat_webhook');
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

            Log::channel('n8n')->error('N8N Chat API Error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new Exception('Error communicating with AI service.');
        } catch (Exception $e) {
            Log::channel('n8n')->error('N8N Service Exception', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Envía un archivo y un mensaje opcional al webhook de importación de N8N.
     *
     * @param UploadedFile|null $file El archivo a procesar.
     * @param string|null $message Mensaje opcional que describe el archivo.
     * @param string|null $sessionId ID de sesión para continuidad de la conversación.
     * @return array La respuesta de n8n.
     * @throws \Exception
     */
    public function sendImportMessage(array $payload): array
    {
        $url = config('services.n8n.import_webhook');

        if (!$url) {
            throw new Exception('N8N Import configuration missing.');
        }

        try {
            $response = Http::timeout(180)->post($url, $payload);

            if ($response->successful()) {
                return $response->json() ?? [];
            }

            Log::channel('n8n')->error('N8N Import API Error', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);

            throw new Exception('Error communicating with AI service.');
        } catch (Exception $e) {
            Log::channel('n8n')->error('N8N Import Exception', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    public function sendImportData(?UploadedFile $file, ?string $message = null, ?string $sessionId = null): array
    {
        $url = config('services.n8n.import_webhook');

        if (!$url) {
            throw new Exception('N8N Import configuration missing.');
        }

        try {
            $http = Http::timeout(60);

            if ($file) {
                $http = $http->attach(
                    'file',
                    file_get_contents($file->getRealPath()),
                    $file->getClientOriginalName()
                );
            }

            $response = $http->post($url, [
                'message' => $message ?? '',
                'sessionId' => $sessionId,
                'timestamp' => now()->toIso8601String(),
            ]);

            if ($response->successful()) {
                return $response->json() ?? ['message' => 'File processed successfully'];
            }

            Log::channel('n8n')->error('N8N Import API Error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new Exception('Error processing file with AI service.');
        } catch (Exception $e) {
            Log::channel('n8n')->error('N8N Import Exception', ['error' => $e->getMessage()]);
            throw $e;
        }
    }
}
