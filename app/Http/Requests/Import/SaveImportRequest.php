<?php

namespace App\Http\Requests\Import;

use Illuminate\Foundation\Http\FormRequest;

class SaveImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'results'                                     => 'required|array|min:1',

            'results.*.proveedor_extraido'                => 'required|array',
            'results.*.proveedor_extraido.nombre'         => 'required|string|max:255',
            'results.*.proveedor_extraido.nif'            => 'nullable|string|max:50',
            'results.*.proveedor_extraido.email'          => 'nullable|email|max:255',
            'results.*.proveedor_extraido.telefono'       => 'nullable|string|max:50',
            'results.*.proveedor_extraido.direccion'      => 'nullable|string|max:500',
            'results.*.proveedor_extraido.web'            => 'nullable|string|max:255',
            'results.*.proveedor_extraido.contacto'       => 'nullable|string|max:255',

            'results.*.metadata'                          => 'nullable|array',
            'results.*.metadata.fileName'                 => 'nullable|string|max:255',

            'results.*.productos'                         => 'present|array',
            'results.*.productos.*.action'                => 'required|string|in:link,create,search',
            'results.*.productos.*.selected_match'        => 'nullable|integer|exists:materials,id',
            'results.*.productos.*.nombre_propuesto'      => 'nullable|string|max:255',
            'results.*.productos.*.nombre'                => 'nullable|string|max:255',
            'results.*.productos.*.modelo'                => 'nullable|string|max:255',
            'results.*.productos.*.descripcion_proveedor' => 'nullable|string|max:1000',
            'results.*.productos.*.descripcion_material'  => 'nullable|string|max:1000',
            'results.*.productos.*.referencia'            => 'nullable|string|max:255',
            'results.*.productos.*.color'                 => 'nullable|string|max:100',
            'results.*.productos.*.dimensiones'           => 'nullable|string|max:255',
            'results.*.productos.*.keyword'               => 'nullable|string|max:255',
            'results.*.productos.*.keywords'              => 'nullable|array',
            'results.*.productos.*.keywords.*'            => 'nullable|string|max:100',
            'results.*.productos.*.unidad'                => 'nullable|string|max:50',
            'results.*.productos.*.cantidad'              => 'nullable|numeric|min:0',
            'results.*.productos.*.precio'                => 'nullable|numeric|min:0',
            'results.*.productos.*.descuento'             => 'nullable|numeric|min:0|max:100',
        ];
    }

    public function messages(): array
    {
        return [
            'results.*.proveedor_extraido.nombre.required' => __('The supplier name is required for each document.'),
            'results.*.productos.*.action.in'              => __('Each product must have a valid action: link or create.'),
            'results.*.productos.*.selected_match.exists'  => __('The selected material does not exist in the catalog.'),
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $results = $this->input('results', []);

            foreach ($results as $rIdx => $result) {
                foreach ($result['productos'] ?? [] as $pIdx => $producto) {
                    $action = $producto['action'] ?? '';

                    if ($action === 'link' && empty($producto['selected_match'])) {
                        $validator->errors()->add(
                            "results.{$rIdx}.productos.{$pIdx}.selected_match",
                            __('You must select a material when linking to an existing one.')
                        );
                    }

                    if ($action === 'create') {
                        $name    = $producto['nombre_propuesto'] ?? '';
                        $nombre  = $producto['nombre'] ?? '';
                        $descPro = $producto['descripcion_proveedor'] ?? '';

                        if (empty(trim($name)) && empty(trim($nombre)) && empty(trim($descPro))) {
                            $validator->errors()->add(
                                "results.{$rIdx}.productos.{$pIdx}.nombre_propuesto",
                                __('A name or description is required to create a new material.')
                            );
                        }
                    }
                }
            }
        });
    }
}
