<?php

namespace App\Http\Controllers;

use App\Http\Requests\Providers\StoreProviderRequest;
use App\Http\Requests\Providers\UpdateProviderRequest;
use App\Models\Provider;
use App\Models\ProviderMaterial;
use App\Traits\HandlesTables;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\RedirectResponse;

class ProviderController extends Controller
{
    use HandlesTables;

    /**
     * Display a listing of the providers.
     */
    public function index(Request $request): Response
    {
        $query = Provider::query()
            ->withCount(['files', 'providerMaterials']);

        $columns = [
            ['key' => 'name', 'label' => __('Name'), 'sortable' => true, 'filterable' => true, 'operator' => 'like'],
            ['key' => 'address', 'label' => __('Address'), 'sortable' => true, 'filterable' => true, 'operator' => 'like'],
            ['key' => 'nif', 'label' => __('NIF'), 'sortable' => true, 'filterable' => true, 'operator' => 'like'],
            ['key' => 'phone', 'label' => __('Phone'), 'sortable' => true, 'filterable' => true, 'operator' => 'like'],
            ['key' => 'email', 'label' => __('Email'), 'sortable' => true, 'filterable' => true, 'operator' => 'like'],
            ['key' => 'files_count', 'label' => __('Files Count'), 'sortable' => true, 'filterable' => false, 'class' => 'w-32 text-center'],
            ['key' => 'provider_materials_count', 'label' => __('Materials Count'), 'sortable' => true, 'filterable' => false, 'class' => 'w-32 text-center'],
            $this->actionsColumn(),
        ];

        $tableData = $this->buildTableData(
            $query,
            $request,
            $columns,
            'name',
            'asc'
        );

        return Inertia::render('Providers/Index', [
            'columns' => $tableData['columns'],
            'providers' => $tableData['items'],
            'filters' => $tableData['filters'],
        ]);
    }

    /**
     * Display the provider's materials.
     */
    public function materials(Request $request, $id): Response|RedirectResponse
    {
        $provider = Provider::find($id);

        if (!$provider) {
            return Redirect::route('providers.index')->with([
                'error' => __('Provider not found.'),
                'group' => 'provider-view',
            ]);
        }

        $query = ProviderMaterial::query()
            ->select([
                'materials.*',
                'provider_files.filename AS fileName',
                'provider_materials.reference AS provReference',
                'provider_materials.description AS provDescription',
                'provider_materials.quantity AS provQuantity',
                'provider_materials.discount AS provDiscount',
                'provider_materials.price AS provPrice'
            ])
            ->join('provider_files', 'provider_materials.provider_file_id', '=', 'provider_files.id')
            ->join('materials', 'provider_materials.material_id', '=', 'materials.id')
            ->whereHas('file', function (Builder $q) use ($provider) {
                $q->where('provider_id', $provider->id);
            });

        $columns = [
            ['key' => 'name', 'label' => __('Material'), 'sortable' => true, 'filterable' => true, 'operator' => 'like', 'db_column' => 'materials.name'],
            ['key' => 'fileName', 'label' => __('File'), 'sortable' => true, 'filterable' => true, 'operator' => 'like', 'db_column' => 'provider_files.filename'],
            ['key' => 'provReference', 'label' => __('Reference'), 'sortable' => true, 'filterable' => true, 'operator' => 'like', 'db_column' => 'provider_materials.reference'],
            ['key' => 'provDescription', 'label' => __('Description'), 'sortable' => true, 'filterable' => true, 'operator' => 'like', 'db_column' => 'provider_materials.description'],
            ['key' => 'provQuantity', 'label' => __('Quantity'), 'sortable' => true, 'filterable' => true, 'operator' => 'like', 'db_column' => 'provider_materials.quantity', 'class' => 'w-32 text-right'],
            ['key' => 'provDiscount', 'label' => __('Discount'), 'sortable' => true, 'filterable' => true, 'operator' => 'like', 'db_column' => 'provider_materials.discount', 'class' => 'w-32 text-right'],
            ['key' => 'provPrice', 'label' => __('Price'), 'sortable' => true, 'filterable' => false, 'operator' => 'like', 'db_column' => 'provider_materials.price', 'class' => 'w-32 text-right'],
        ];

        $tableData = $this->buildTableData(
            $query,
            $request,
            $columns,
            'name',
            'asc'
        );

        return Inertia::render('Providers/Materials', [
            'provider' => $provider,
            'columns' => $tableData['columns'],
            'materials' => $tableData['items'],
            'filters' => $tableData['filters'],
        ]);
    }

    /**
     * Show the form for creating a new provider.
     */
    public function create(): Response
    {
        return Inertia::render('Providers/Create');
    }

    /**
     * Store a newly created provider in storage.
     */
    public function store(StoreProviderRequest $request): RedirectResponse
    {
        Provider::create($request->validated());

        return Redirect::route('providers.index')->with([
            'success' => __('Provider created successfully.'),
            'group' => 'provider-store',
        ]);
    }

    /**
     * Show the form for editing the specified provider.
     */
    public function edit($id): Response|RedirectResponse
    {
        $provider = Provider::find($id);

        if (!$provider) {
            return Redirect::route('providers.index')->with([
                'error' => __('Provider not found.'),
                'group' => 'provider',
            ]);
        }

        return Inertia::render('Providers/Edit', [
            'provider' => $provider,
        ]);
    }

    /**
     * Update the specified provider in storage.
     */
    public function update(UpdateProviderRequest $request, $id): RedirectResponse
    {
        $provider = Provider::find($id);

        if (!$provider) {
            return Redirect::route('providers.index')->with([
                'error' => __('Provider not found.'),
                'group' => 'provider',
            ]);
        }

        $provider->update($request->validated());

        return Redirect::route('providers.index')->with([
            'success' => __('Provider updated successfully.'),
            'group' => 'provider-update-' . $provider->id,
        ]);
    }

    /**
     * Remove the specified provider from storage.
     */
    public function destroy($id): RedirectResponse
    {
        $provider = Provider::find($id);

        if (!$provider) {
            return Redirect::route('providers.index')->with([
                'error' => __('Provider not found or already deleted.'),
                'group' => 'provider',
            ]);
        }

        $provider->delete();

        return Redirect::route('providers.index')->with([
            'success' => __('Provider deleted successfully.'),
            'group' => 'provider-delete-' . $id,
        ]);
    }
}
