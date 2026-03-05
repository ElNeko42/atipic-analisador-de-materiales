<?php

namespace App\Traits;

use Illuminate\Contracts\Validation\Validator;

trait HandlesValidationErrors
{
    public $groupName = null;

    /**
     * Maneja un intento de validación fallido.
     *
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function failedValidation(Validator $validator)
    {
        session()->flash('error', __('The given data was invalid.'));
        session()->flash('group', $this->groupName);

        parent::failedValidation($validator);
    }
}
