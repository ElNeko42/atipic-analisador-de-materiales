<?php

namespace App\Http\Controllers;

use App\Services\N8nService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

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
    public function index(): Response
    {
        return Inertia::render('Import');
    }

    /**
     * Maneja la carga de archivos de importación a n8n para su procesamiento.
     */
    public function send(Request $request)
    {
        $request->validate([
            'files.*' => 'required|file|mimes:csv,xlsx,xls,pdf|max:10240',
            'message' => 'nullable|string',
        ]);

        $results = [];

        try {
            if ($request->hasFile('files')) {
                foreach ($request->file('files') as $file) {
                    $results[] = $this->n8nService->sendImportData(
                        $file,
                        $request->input('message')
                    );
                }
            }

            return back()->with('data', [
                'success' => true,
                'message' => __('Files sent to AI for processing.'),
                'results' => $results
            ]);
        } catch (Exception $e) {
            Log::error('Import processing error: ' . $e->getMessage());
            return back()->withErrors(['error' => __('Failed to process files with AI service.')]);
        }
    }
}
