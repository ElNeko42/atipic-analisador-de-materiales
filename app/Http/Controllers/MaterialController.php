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
use Spatie\QueryBuilder\QueryBuilder;

class MaterialController extends Controller
{
    use HandlesTables;

    /**
     * Display a listing of the materials.
     */
    public function index(Request $request): Response
    {
        $columns = [
            ['key' => 'name', 'label' => __('Name'), 'sort' => true, 'filter' => true],
            ['key' => 'model', 'label' => __('Model'), 'sort' => true, 'filter' => true],
            ['key' => 'description', 'label' => __('Description'), 'sort' => true, 'filter' => true],
            ['key' => 'color', 'label' => __('Color'), 'sort' => true, 'filter' => true],
            ['key' => 'dimensions', 'label' => __('Dimensions'), 'sort' => true, 'filter' => true],
            ['key' => 'unit', 'label' => __('Unit'), 'sort' => true, 'filter' => true, 'class' => 'w-32'],
            $this->actionsColumn(),
        ];

        $query = QueryBuilder::for(Material::class)
            ->allowedFilters($this->getAllowedFilters($columns))
            ->allowedSorts($this->getAllowedSorts($columns))
            ->defaultSort('name');

        return Inertia::render('Materials/Index', [
            'columns' => $this->prepareColumns($columns),
            'materials' => $this->paginateTable($query, $request),
            'filters' => $this->getTableState($request),
            'config' => $this->getTableConfig($columns, 'name', [10, 25, 50, 100], 25),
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
