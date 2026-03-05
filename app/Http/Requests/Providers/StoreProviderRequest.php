<?php

namespace App\Http\Requests\Providers;

use App\Traits\HandlesValidationErrors;
use Illuminate\Foundation\Http\FormRequest;

class StoreProviderRequest extends FormRequest
{
    use HandlesValidationErrors;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'unique:providers,name'],
            'address' => ['nullable', 'string', 'max:255'],
            'nif' => ['nullable', 'string', 'max:50', 'unique:providers,nif'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255', 'unique:providers,email'],
            'website' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string'],
        ];
    }

    protected function prepareForValidation()
    {
        $this->groupName = 'provider-store';
    }
}
