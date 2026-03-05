<?php

namespace App\Http\Controllers;

use App\Http\Requests\Materials\StoreMaterialRequest;
use App\Http\Requests\Materials\UpdateMaterialRequest;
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

        $columns = [
            ['key' => 'name', 'label' => __('Name'), 'sortable' => true, 'filterable' => true, 'operator' => 'like'],
            ['key' => 'model', 'label' => __('Model'), 'sortable' => true, 'filterable' => true, 'operator' => 'like'],
            ['key' => 'description', 'label' => __('Description'), 'sortable' => true, 'filterable' => true, 'operator' => 'like'],
            ['key' => 'color', 'label' => __('Color'), 'sortable' => true, 'filterable' => true, 'operator' => 'like'],
            ['key' => 'dimensions', 'label' => __('Dimensions'), 'sortable' => true, 'filterable' => true, 'operator' => 'like'],
            ['key' => 'unit', 'label' => __('Unit'), 'sortable' => true, 'filterable' => true, 'operator' => 'like', 'class' => 'w-32'],
            $this->actionsColumn(),
        ];

        $tableData = $this->buildTableData(
            $query,
            $request,
            $columns,
            'name',
            'asc'
        );

        return Inertia::render('Materials/Index', [
            'columns' => $tableData['columns'],
            'materials' => $tableData['items'],
            'filters' => $tableData['filters'],
        ]);
    }

    /**
     * Show the form for creating a new material.
     */
    public function create(): Response
    {
        return Inertia::render('Materials/Create');
    }

    /**
     * Store a newly created material in storage.
     */
    public function store(StoreMaterialRequest $request): RedirectResponse
    {
        Material::create($request->validated());

        return Redirect::route('materials.index')->with([
            'success' => __('Material created successfully.'),
            'group' => 'material-store',
        ]);
    }

    /**
     * Show the form for editing the specified material.
     */
    public function edit($id): Response|RedirectResponse
    {
        $material = Material::find($id);

        if (!$material) {
            return Redirect::route('materials.index')->with([
                'error' => __('Material not found.'),
                'group' => 'material',
            ]);
        }

        return Inertia::render('Materials/Edit', [
            'material' => $material,
        ]);
    }

    /**
     * Update the specified material in storage.
     */
    public function update(UpdateMaterialRequest $request, $id): RedirectResponse
    {
        $material = Material::find($id);

        if (!$material) {
            return Redirect::route('materials.index')->with([
                'error' => __('Material not found.'),
                'group' => 'material',
            ]);
        }

        $material->update($request->validated());

        return Redirect::route('materials.index')->with([
            'success' => __('Material updated successfully.'),
            'group' => 'material-update-' . $material->id,
        ]);
    }

    /**
     * Remove the specified material from storage.
     */
    public function destroy($id): RedirectResponse
    {
        $material = Material::find($id);

        if (!$material) {
            return Redirect::route('materials.index')->with([
                'error' => __('Material not found or already deleted.'),
                'group' => 'material',
            ]);
        }

        $material->delete();

        return Redirect::route('materials.index')->with([
            'success' => __('Material deleted successfully.'),
            'group' => 'material-delete-' . $id,
        ]);
    }
}
