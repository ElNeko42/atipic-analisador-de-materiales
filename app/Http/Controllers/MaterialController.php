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
     * Muestra la lista de materiales.
     */
    public function index(Request $request): Response
    {
        $columns = [
            ['key' => 'id', 'label' => __('materials.id'), 'sort' => true, 'filter' => false, 'class' => 'w-16'],
            ['key' => 'name', 'label' => __('materials.name'), 'sort' => true, 'filter' => true],
            ['key' => 'model', 'label' => __('materials.model'), 'sort' => true, 'filter' => true],
            ['key' => 'description', 'label' => __('materials.description'), 'sort' => true, 'filter' => true],
            ['key' => 'color', 'label' => __('materials.color'), 'sort' => true, 'filter' => true],
            ['key' => 'dimensions', 'label' => __('materials.dimensions'), 'sort' => true, 'filter' => true],
            ['key' => 'unit', 'label' => __('materials.unit'), 'sort' => true, 'filter' => true, 'class' => 'w-32'],
            $this->actionsColumn(),
        ];
        $defaultSort = 'name';
        $defaultPerPage = 25;

        $query = QueryBuilder::for(Material::class)
            ->allowedFilters($this->getAllowedFilters($columns))
            ->allowedSorts($this->getAllowedSorts($columns))
            ->defaultSort($defaultSort);

        return Inertia::render('Materials/Index', [
            'columns' => $this->prepareColumns($columns),
            'data' => $this->paginateTable($columns, $query, $request, $defaultPerPage),
            'filters' => $this->getTableState($request),
            'config' => $this->getTableConfig($defaultSort, $defaultPerPage, [25, 50, 100], false, true),
        ]);
    }

    /**
     * Muestra el formulario para crear un nuevo material.
     */
    public function create(): Response
    {
        return Inertia::render('Materials/Create');
    }

    /**
     * Almacena un nuevo material en la base de datos.
     */
    public function store(StoreMaterialRequest $request): RedirectResponse
    {
        Material::create($request->validated());

        return Redirect::route('materials.index')->with($this->createToast('success', __('materials.created'), 'material-store'));
    }

    /**
     * Muestra el formulario para editar el material especificado.
     */
    public function edit($id): Response|RedirectResponse
    {
        $material = Material::find($id);

        if (!$material) {
            return Redirect::route('materials.index')->with($this->createToast('error', __('materials.not_found'), 'material'));
        }

        return Inertia::render('Materials/Edit', [
            'material' => $material,
        ]);
    }

    /**
     * Actualiza el material especificado en la base de datos.
     */
    public function update(UpdateMaterialRequest $request, $id): RedirectResponse
    {
        $material = Material::find($id);

        if (!$material) {
            return Redirect::route('materials.index')->with($this->createToast('error', __('materials.not_found'), 'material'));
        }

        $material->update($request->validated());

        return Redirect::route('materials.index')->with($this->createToast('success', __('materials.updated'), 'material-update-' . $material->id));
    }

    /**
     * Elimina el material especificado de la base de datos.
     */
    public function destroy($id): RedirectResponse
    {
        $material = Material::find($id);

        if (!$material) {
            return Redirect::route('materials.index')->with($this->createToast('error', __('materials.not_found_deleted'), 'material'));
        }

        $material->delete();

        return Redirect::route('materials.index')->with($this->createToast('success', __('materials.deleted'), 'material-delete-' . $id));
    }
}
