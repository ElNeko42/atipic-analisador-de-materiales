<?php

namespace App\Http\Requests\Providers;

use App\Traits\HandlesValidationErrors;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProviderRequest extends FormRequest
{
    use HandlesValidationErrors;

    private $providerId = null;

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
            'name' => ['required', 'string', 'max:255', 'unique:providers,name,' . $this->providerId],
            'address' => ['nullable', 'string', 'max:255'],
            'nif' => ['nullable', 'string', 'max:50', 'unique:providers,nif,' . $this->providerId],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255', 'unique:providers,email,' . $this->providerId],
            'website' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string'],

        ];
    }

    protected function prepareForValidation()
    {
        $provider = $this->route('provider');
        $this->providerId = is_object($provider) ? $provider->id : $provider;

        $this->groupName = 'provider-update-' . $this->providerId;
    }
}
