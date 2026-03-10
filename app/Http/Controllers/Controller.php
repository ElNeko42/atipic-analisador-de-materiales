<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /**
     * Creamos un toast
     *
     * @param string $type
     * @param string $message
     * @param string|null $group
     * @return array
     */
    protected function createToast(string $type, string $message, ?string $group = null): array
    {
        return [
            'toastType' => $type,
            'toastMessage' => $message,
            'toastGroup' => $group,
        ];
    }
}
