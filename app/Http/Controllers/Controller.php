<?php

namespace App\Http\Controllers;

use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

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


    /**
     * Limpia un directorio.
     *
     * @param string $pathDir
     * @param bool $force Si es true, forzará la limpieza incluso si hay archivos restantes.
     * @return void
     */
    protected function cleanDir(string $pathDir, bool $force = false): void
    {
        try {
            if (Storage::disk('local')->exists($pathDir)) {
                $remaining = Storage::disk('local')->files($pathDir);
                if (empty($remaining) || $force) {
                    Storage::disk('local')->deleteDirectory($pathDir);
                }
            }
        } catch (Exception $e) {
            Log::warning('Error cleaning up path directory', [
                'path_dir'   => $pathDir,
                'force'      => $force,
                'error'      => $e->getMessage(),
            ]);
        }
    }
}
