<?php

namespace App\Http\Requests\Materials;

use App\Traits\HandlesValidationErrors;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMaterialRequest extends FormRequest
{
    use HandlesValidationErrors;

    private $materialId = null;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'unique:materials,name,' . $this->materialId],
            'model' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'color' => ['nullable', 'string', 'max:100'],
            'dimensions' => ['nullable', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:50'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string'],
        ];
    }

    protected function prepareForValidation()
    {
        $material = $this->route('material');
        $this->materialId = is_object($material) ? $material->id : $material;

        $this->groupName = 'material-update-' . $this->materialId;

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
