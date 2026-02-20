<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ImportController extends Controller
{
    /**
     * Display the import view.
     */
    public function index(): Response
    {
        return Inertia::render('Import');
    }

    /**
     * Handle the import file upload more later.
     */
    public function store(Request $request)
    {
        $request->validate([
            'files.*' => 'nullable|file|mimes:csv,xlsx,xls,pdf|max:10240',
            'message' => 'nullable|string',
        ]);

        // Lógica a procesar ficheros con IA y almacenar resultados en base de datos

        return back()->with('message', 'Files received for processing.');
    }
}
