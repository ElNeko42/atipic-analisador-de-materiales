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
     * Display the import view.
     */
    public function index(): Response
    {
        return Inertia::render('Import');
    }

    /**
     * Handle the import file upload to n8n for processing.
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
                'message' => 'Files sent to AI for processing.',
                'results' => $results
            ]);
        } catch (Exception $e) {
            Log::error('Import processing error: ' . $e->getMessage());
            return back()->withErrors(['error' => 'Failed to process files with AI service.']);
        }
    }
}
