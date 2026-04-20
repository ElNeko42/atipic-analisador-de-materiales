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
            'results'                                       => 'required|array|min:1',

            'results.*.provider'                            => 'required|array',
            'results.*.provider.name'                       => 'required|string|max:255',
            'results.*.provider.nif'                        => 'nullable|string|max:50',
            'results.*.provider.email'                      => 'nullable|email|max:255',
            'results.*.provider.phone'                      => 'nullable|string|max:50',
            'results.*.provider.address'                    => 'nullable|string|max:500',
            'results.*.provider.website'                    => 'nullable|string|max:255',
            'results.*.provider.contact'                    => 'nullable|string|max:255',

            'results.*.metadata'                            => 'nullable|array',
            'results.*.metadata.fileName'                   => 'nullable|string|max:255',
            'results.*.metadata.importSessionFileId'        => 'nullable|integer',

            'results.*.materials'                           => 'present|array',
            'results.*.materials.*.action'                  => 'required|string|in:link,create,search',
            'results.*.materials.*.selected_match'          => 'nullable|integer|exists:materials,id',
            'results.*.materials.*.proposed_name'           => 'nullable|string|max:255',
            'results.*.materials.*.name'                    => 'nullable|string|max:255',
            'results.*.materials.*.model'                   => 'nullable|string|max:255',
            'results.*.materials.*.provider_description'    => 'nullable|string|max:1000',
            'results.*.materials.*.material_description'    => 'nullable|string|max:1000',
            'results.*.materials.*.reference'               => 'nullable|string|max:255',
            'results.*.materials.*.color'                   => 'nullable|string|max:100',
            'results.*.materials.*.dimensions'              => 'nullable|string|max:255',
            'results.*.materials.*.keyword'                 => 'nullable|string|max:255',
            'results.*.materials.*.keywords'                => 'nullable|array',
            'results.*.materials.*.keywords.*'              => 'nullable|string|max:100',
            'results.*.materials.*.unit'                    => 'nullable|string|max:50',
            'results.*.materials.*.quantity'                => 'nullable|numeric|min:0',
            'results.*.materials.*.price'                   => 'nullable|numeric|min:0',
            'results.*.materials.*.discount'                => 'nullable|numeric|min:0|max:100',
        ];
    }

    public function messages(): array
    {
        return [
            'results.*.provider.name.required'            => __('The supplier name is required for each document.'),
            'results.*.materials.*.action.in'             => __('Each material must have a valid action: link or create.'),
            'results.*.materials.*.selected_match.exists' => __('The selected material does not exist in the catalog.'),
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $results = $this->input('results', []);

            foreach ($results as $rIdx => $result) {
                foreach ($result['materials'] ?? [] as $mIdx => $material) {
                    $action = $material['action'] ?? '';

                    if ($action === 'link' && empty($material['selected_match'])) {
                        $validator->errors()->add(
                            "results.{$rIdx}.materials.{$mIdx}.selected_match",
                            __('You must select a material when linking to an existing one.')
                        );
                    }

                    if ($action === 'create') {
                        $proposedName = $material['proposed_name'] ?? '';
                        $name         = $material['name'] ?? '';
                        $providerDesc = $material['provider_description'] ?? '';

                        if (empty(trim($proposedName)) && empty(trim($name)) && empty(trim($providerDesc))) {
                            $validator->errors()->add(
                                "results.{$rIdx}.materials.{$mIdx}.proposed_name",
                                __('A name or description is required to create a new material.')
                            );
                        }
                    }
                }
            }
        });
    }
}
