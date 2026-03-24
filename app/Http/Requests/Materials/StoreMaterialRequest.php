<?php

namespace App\Http\Requests\Materials;

use App\Traits\HandlesValidationErrors;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMaterialRequest extends FormRequest
{
    use HandlesValidationErrors;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('materials')
                    ->where('name', $this->name)
                    ->where('model', $this->model)
                    ->where('color', $this->color)
                    ->where('dimensions', $this->dimensions),
            ],
            'model' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'color' => ['nullable', 'string', 'max:100'],
            'dimensions' => ['nullable', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:50'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => __('materials.unique_error'),
        ];
    }

    protected function prepareForValidation()
    {
        $this->groupName = 'material-store';

        if ($this->has('tags') && !empty($this->tags)) {
            $this->merge([
                'tags' => array_map('trim', explode(',', $this->tags))
            ]);
        } else {
            $this->merge([
                'tags' => []
            ]);
        }
    }
}
