<?php

namespace App\Traits;

use Illuminate\Contracts\Validation\Validator;

trait HandlesValidationErrors
{
    /**
     * Handle a failed validation attempt.
     *
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function failedValidation(Validator $validator)
    {
        session()->flash('error', __('The given data was invalid.'));

        parent::failedValidation($validator);
    }
}
