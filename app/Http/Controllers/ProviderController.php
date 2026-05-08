<?php

namespace App\Http\Controllers;

use App\Http\Requests\Providers\StoreProviderRequest;
use App\Http\Requests\Providers\UpdateProviderRequest;
use App\Models\Provider;
use App\Models\ProviderFile;
use App\Models\ProviderMaterial;
use App\Traits\HandlesTables;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\RedirectResponse;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class ProviderController extends Controller
{
    use HandlesTables;

    /**
     * Muestra la lista de proveedores.
     */
    public function index(Request $request): Response
    {
        $columns = [
            ['key' => 'name', 'label' => __('providers.name'), 'sort' => true, 'filter' => true],
            ['key' => 'address', 'label' => __('providers.address'), 'sort' => true, 'filter' => true],
            ['key' => 'nif', 'label' => __('providers.nif'), 'sort' => true, 'filter' => true],
            ['key' => 'phone', 'label' => __('providers.phone'), 'sort' => true, 'filter' => true],
            ['key' => 'email', 'label' => __('providers.email'), 'sort' => true, 'filter' => true],
            ['key' => 'files_count', 'label' => __('providers.files_count'), 'sort' => true, 'class' => 'w-32 text-center'],
            ['key' => 'provider_materials_count', 'label' => __('providers.materials_count'), 'sort' => true, 'class' => 'w-32 text-center'],
            $this->actionsColumn(),
        ];
        $defaultSort = 'name';

        $query = QueryBuilder::for(
            Provider::query()->withCount(['files', 'providerMaterials'])
        )
            ->allowedFilters($this->getAllowedFilters($columns))
            ->allowedSorts($this->getAllowedSorts($columns))
            ->defaultSort($defaultSort);

        return Inertia::render('Providers/Index', $this->buildTableProps($request, $query, $columns, [
            'defaultSort' => $defaultSort
        ]));
    }

    /**
     * Muestra los materiales del proveedor.
     */
    public function materials(Request $request, $id): Response|RedirectResponse
    {
        $provider = Provider::find($id);

        if (!$provider) {
            return Redirect::route('providers.index')->with($this->createToast('error', __('providers.not_found'), 'provider-view'));
        }

        $columns = [
            [
                'key' => 'name',
                'label' => __('providers.materials.name'),
                'sort' => AllowedSort::field('name', 'materials.name'),
                'filter' => AllowedFilter::partial('name', 'materials.name')
            ],
            [
                'key' => 'model',
                'label' => __('providers.materials.model'),
                'sort' => AllowedSort::field('model', 'materials.model'),
                'filter' => AllowedFilter::partial('model', 'materials.model'),
                'hidden' => true,
            ],
            [
                'key' => 'color',
                'label' => __('providers.materials.color'),
                'sort' => AllowedSort::field('color', 'materials.color'),
                'filter' => AllowedFilter::partial('color', 'materials.color'),
                'hidden' => true,
            ],
            [
                'key' => 'dimensions',
                'label' => __('providers.materials.dimensions'),
                'sort' => AllowedSort::field('dimensions', 'materials.dimensions'),
                'filter' => AllowedFilter::partial('dimensions', 'materials.dimensions'),
                'hidden' => true,
            ],
            [
                'key' => 'fileName',
                'label' => __('providers.materials.file'),
                'sort' => AllowedSort::field('fileName', 'provider_files.filename'),
                'filter' => AllowedFilter::partial('fileName', 'provider_files.filename')
            ],
            [
                'key' => 'provReference',
                'label' => __('providers.materials.reference'),
                'sort' => AllowedSort::field('provReference', 'provider_materials.reference'),
                'filter' => AllowedFilter::partial('provReference', 'provider_materials.reference')
            ],
            [
                'key' => 'provDescription',
                'label' => __('providers.materials.description'),
                'class' => 'max-w-xs',
                'sort' => AllowedSort::field('provDescription', 'provider_materials.description'),
                'filter' => AllowedFilter::partial('provDescription', 'provider_materials.description')
            ],
            [
                'key' => 'provQuantity',
                'label' => __('providers.materials.quantity'),
                'class' => 'w-32 text-right',
                'sort' => AllowedSort::field('provQuantity', 'provider_materials.quantity'),
                'filter' => AllowedFilter::partial('provQuantity', 'provider_materials.quantity')
            ],
            [
                'key' => 'provDiscount',
                'label' => __('providers.materials.discount'),
                'class' => 'w-32 text-right',
                'sort' => AllowedSort::field('provDiscount', 'provider_materials.discount'),
                'filter' => AllowedFilter::partial('provDiscount', 'provider_materials.discount')
            ],
            [
                'key' => 'provTotalPrice',
                'label' => __('providers.materials.total_price'),
                'class' => 'w-32 text-right',
                'format' => fn($val) => number_format((float)$val, 2),
            ],
            [
                'key' => 'provUnitPrice',
                'label' => __('providers.materials.unit_price'),
                'class' => 'w-32 text-right',
                'format' => fn($val) => number_format($val, 2),
            ],
            $this->actionsColumn('w-20'),
        ];
        $defaultSort = 'name';
        $defaultPerPage = 50;

        $baseQuery = ProviderMaterial::query()
            ->select([
                'provider_materials.id',
                'materials.name',
                'materials.model',
                'materials.color',
                'materials.dimensions',
                'materials.unit',
                'import_session_files.file_name AS fileName',
                'provider_files.id AS providerFileId',
                'provider_files.file_path AS filePath',
                'provider_materials.reference AS provReference',
                'provider_materials.description AS provDescription',
                'provider_materials.quantity AS provQuantity',
                'provider_materials.discount AS provDiscount',
                'provider_materials.price AS provPrice',
                'provider_materials.unit_price AS provUnitPrice',
                'provider_materials.total_price AS provTotalPrice',
            ])
            ->join('provider_files', 'provider_materials.provider_file_id', '=', 'provider_files.id')
            ->leftJoin('import_session_files', 'provider_files.import_session_file_id', '=', 'import_session_files.id')
            ->join('materials', 'provider_materials.material_id', '=', 'materials.id')
            ->whereHas('file', function (Builder $q) use ($provider) {
                $q->where('provider_id', $provider->id);
            });

        $query = QueryBuilder::for($baseQuery)
            ->allowedFilters($this->getAllowedFilters($columns))
            ->allowedSorts($this->getAllowedSorts($columns))
            ->defaultSort($defaultSort)
            ->tap(fn($q) => $q->orderBy('provider_materials.id'));

        return Inertia::render('Providers/Materials', array_merge($this->buildTableProps($request, $query, $columns, [
            'defaultSort' => $defaultSort,
            'defaultPerPage' => $defaultPerPage,
            'perPageOptions' => [50, 100, 250],
            'showColumnsToggle' => true,
        ]), [
            'provider' => $provider,
        ]));
    }

    /**
     * Muestra el formulario para crear un nuevo proveedor.
     */
    public function create(): Response
    {
        return Inertia::render('Providers/Create');
    }

    /**
     * Almacena un nuevo proveedor en la base de datos.
     */
    public function store(StoreProviderRequest $request): RedirectResponse
    {
        Provider::create($request->validated());

        return Redirect::route('providers.index')->with($this->createToast('success', __('providers.created'), 'provider-store'));
    }

    /**
     * Muestra el formulario para editar el proveedor especificado.
     */
    public function edit($id): Response|RedirectResponse
    {
        $provider = Provider::find($id);

        if (!$provider) {
            return Redirect::route('providers.index')->with($this->createToast('error', __('providers.not_found'), 'provider'));
        }

        return Inertia::render('Providers/Edit', [
            'provider' => $provider,
        ]);
    }

    /**
     * Actualiza el proveedor especificado en la base de datos.
     */
    public function update(UpdateProviderRequest $request, $id): RedirectResponse
    {
        $provider = Provider::find($id);

        if (!$provider) {
            return Redirect::route('providers.index')->with($this->createToast('error', __('providers.not_found'), 'provider'));
        }

        $provider->update($request->validated());

        return Redirect::route('providers.index')->with($this->createToast('success', __('providers.updated'), 'provider-update-' . $provider->id));
    }

    public function updateMaterial(Request $request, Provider $provider, ProviderMaterial $providerMaterial): RedirectResponse
    {
        if ($providerMaterial->file->provider_id !== $provider->id) {
            abort(403);
        }

        $data = $request->validate([
            'reference'   => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'quantity'    => 'required|numeric|min:0',
            'price'       => 'required|numeric|min:0',
            'discount'    => 'required|numeric|min:0|max:100',
        ]);

        $price    = (float) $data['price'];
        $quantity = (float) $data['quantity'];
        $discount = (float) $data['discount'];

        $providerMaterial->update([
            'reference'   => $data['reference'] ?? null,
            'description' => $data['description'] ?? null,
            'quantity'    => $quantity,
            'price'       => $price,
            'unit_price'  => $price,
            'discount'    => $discount,
            'total_price' => round($price * $quantity * (1 - $discount / 100), 2),
        ]);

        return Redirect::back()->with($this->createToast('success', __('providers.materials.updated'), 'material-update-' . $providerMaterial->id));
    }

    public function destroyMaterial(Provider $provider, ProviderMaterial $providerMaterial): RedirectResponse
    {
        if ($providerMaterial->file->provider_id !== $provider->id) {
            abort(403);
        }

        $providerMaterial->delete();

        return Redirect::back()->with($this->createToast('success', __('providers.materials.deleted'), 'material-delete-' . $providerMaterial->id));
    }

    public function serveFile(Provider $provider, ProviderFile $providerFile)
    {
        if ($providerFile->provider_id !== $provider->id) {
            abort(403);
        }

        if (!$providerFile->file_path || !Storage::disk('private')->exists($providerFile->file_path)) {
            abort(404, __('File not found.'));
        }

        $absolutePath = Storage::disk('private')->path($providerFile->file_path);
        $mimeType     = Storage::disk('private')->mimeType($providerFile->file_path) ?: 'application/octet-stream';
        $fileName     = basename($providerFile->file_path);

        return response()->stream(
            function () use ($absolutePath) {
                $stream = fopen($absolutePath, 'rb');
                fpassthru($stream);
                fclose($stream);
            },
            200,
            [
                'Content-Type'        => $mimeType,
                'Content-Disposition' => 'inline; filename="' . rawurlencode($fileName) . '"',
                'Content-Length'      => filesize($absolutePath),
                'Cache-Control'       => 'private, no-store',
            ]
        );
    }

    /**
     * Elimina el proveedor especificado de la base de datos.
     */
    public function destroy($id): RedirectResponse
    {
        $provider = Provider::find($id);

        if (!$provider) {
            return Redirect::route('providers.index')->with($this->createToast('error', __('providers.not_found_deleted'), 'provider'));
        }

        $provider->delete();

        return Redirect::route('providers.index')->with($this->createToast('success', __('providers.deleted'), 'provider-delete-' . $id));
    }
}
