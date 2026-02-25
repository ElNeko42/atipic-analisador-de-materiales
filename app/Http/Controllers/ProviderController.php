<?php

namespace App\Http\Controllers;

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

        $tableData = $this->buildTableData(
            $query,
            $request,
            [
                'name' => ['operator' => 'like'],
                'address' => ['operator' => 'like'],
                'phone' => ['operator' => 'like'],
                'email' => ['operator' => 'like']
            ],
            'name',
            'asc'
        );

        return Inertia::render('Provider/Index', [
            'providers' => $tableData['items'],
            'filters' => $tableData['filters'],
        ]);
    }

    /**
     * Display the provider's materials.
     */
    public function materials(Request $request, Provider $provider): Response
    {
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

        $tableData = $this->buildTableData(
            $query,
            $request,
            [
                'name' => ['column' => 'materials.name', 'operator' => 'like'],
                'fileName' => ['column' => 'provider_files.filename', 'operator' => 'like'],
                'provReference' => ['column' => 'provider_materials.reference', 'operator' => 'like'],
                'provDescription' => ['column' => 'provider_materials.description', 'operator' => 'like'],
                'provQuantity' => ['column' => 'provider_materials.quantity', 'operator' => 'like'],
                'provDiscount' => ['column' => 'provider_materials.discount', 'operator' => 'like'],
                'provPrice' => ['column' => 'provider_materials.price', 'operator' => 'like']
            ],
            'name',
            'asc'
        );

        return Inertia::render('Provider/Materials', [
            'provider' => $provider,
            'materials' => $tableData['items'],
            'filters' => $tableData['filters'],
        ]);
    }

    /**
     * Show the form for creating a new provider.
     */
    public function create(): Response
    {
        return Inertia::render('Provider/Create');
    }

    /**
     * Store a newly created provider in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'nullable|string|max:255',
            'nif' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|url|max:255',
            'notes' => 'nullable|string',
        ]);

        Provider::create($validated);

        return Redirect::route('provider.index')->with('message', __('Provider created successfully.'));
    }

    /**
     * Show the form for editing the specified provider.
     */
    public function edit(Provider $provider): Response
    {
        return Inertia::render('Provider/Edit', [
            'provider' => $provider,
        ]);
    }

    /**
     * Update the specified provider in storage.
     */
    public function update(Request $request, Provider $provider): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'nullable|string|max:255',
            'nif' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|url|max:255',
            'notes' => 'nullable|string',
        ]);

        $provider->update($validated);

        return Redirect::route('provider.index')->with('message', __('Provider updated successfully.'));
    }

    /**
     * Remove the specified provider from storage.
     */
    public function destroy(Provider $provider): RedirectResponse
    {
        $provider->delete();

        return Redirect::route('provider.index')->with('message', __('Provider deleted successfully.'));
    }
}
