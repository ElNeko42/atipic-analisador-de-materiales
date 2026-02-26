<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMaterialRequest;
use App\Http\Requests\UpdateMaterialRequest;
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
            ['key' => 'name', 'label' => __('Name'), 'sortable' => true, 'filterable' => true, 'operator' => 'like', 'class' => 'w-1/4'],
            ['key' => 'model', 'label' => __('Model'), 'sortable' => true, 'filterable' => true, 'operator' => 'like', 'class' => 'w-1/6'],
            ['key' => 'description', 'label' => __('Description'), 'sortable' => true, 'filterable' => true, 'operator' => 'like', 'class' => 'w-1/3'],
            ['key' => 'color', 'label' => __('Color'), 'sortable' => true, 'filterable' => true, 'operator' => 'like', 'class' => 'w-1/6'],
            ['key' => 'dimensions', 'label' => __('Dimensions'), 'sortable' => true, 'filterable' => true, 'operator' => 'like', 'class' => 'w-1/6'],
            ['key' => 'unit', 'label' => __('Unit'), 'sortable' => true, 'filterable' => false, 'class' => 'w-1/12'],
        ];

        $tableData = $this->buildTableData(
            $query,
            $request,
            $columns,
            'name',
            'asc'
        );

        return Inertia::render('Material/Index', [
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
        return Inertia::render('Material/Create');
    }

    /**
     * Store a newly created material in storage.
     */
    public function store(StoreMaterialRequest $request): RedirectResponse
    {
        Material::create($request->validated());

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
    public function update(UpdateMaterialRequest $request, Material $material): RedirectResponse
    {
        $material->update($request->validated());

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
