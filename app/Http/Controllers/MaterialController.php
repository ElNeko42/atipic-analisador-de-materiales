<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Traits\HandlesTables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\RedirectResponse;

class MaterialController extends Controller
{
    use HandlesTables;

    /**
     * Display a listing of the materials.
     */
    public function index(Request $request): Response
    {
        $query = Material::query();

        $tableData = $this->buildTableData(
            $query,
            $request,
            [
                'name' => ['operator' => 'like'],
                'model' => ['operator' => 'like'],
                'description' => ['operator' => 'like'],
                'color' => ['operator' => 'like'],
                'dimensions' => ['operator' => 'like']
            ],
            'name',
            'asc'
        );

        return Inertia::render('Material/Index', [
            'materials' => $tableData['items'],
            'filters' => $tableData['filters'],
        ]);
    }

    /**
     * Show the form for creating a new material.
     */
    public function create(): Response
    {
        return Inertia::render('Material/Create');
    }

    /**
     * Store a newly created material in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'model' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'color' => 'nullable|string|max:100',
            'dimensions' => 'nullable|string|max:255',
            'unit' => 'required|string|max:50',
            'tags' => 'nullable|string',
        ]);

        if (!empty($validated['tags'])) {
            $validated['tags'] = array_map('trim', explode(',', $validated['tags']));
        } else {
            $validated['tags'] = [];
        }

        Material::create($validated);

        return Redirect::route('material.index')->with('message', __('Material created successfully.'));
    }

    /**
     * Show the form for editing the specified material.
     */
    public function edit(Material $material): Response
    {
        return Inertia::render('Material/Edit', [
            'material' => $material,
        ]);
    }

    /**
     * Update the specified material in storage.
     */
    public function update(Request $request, Material $material): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'model' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'color' => 'nullable|string|max:100',
            'dimensions' => 'nullable|string|max:255',
            'unit' => 'required|string|max:50',
            'tags' => 'nullable|string',
        ]);

        if (!empty($validated['tags'])) {
            $validated['tags'] = array_map('trim', explode(',', $validated['tags']));
        } else {
            $validated['tags'] = [];
        }

        $material->update($validated);

        return Redirect::route('material.index')->with('message', __('Material updated successfully.'));
    }

    /**
     * Remove the specified material from storage.
     */
    public function destroy(Material $material): RedirectResponse
    {
        $material->delete();

        return Redirect::route('material.index')->with('message', __('Material deleted successfully.'));
    }
}
