<?php

namespace App\Traits;

use Illuminate\Http\Request;
use Spatie\QueryBuilder\QueryBuilder;

trait HandlesTables
{
    /**
     * Obtiene la configuración de la columna de acciones para las tablas.
     *
     * @param string $class
     * @return array
     */
    protected function actionsColumn(string $class = 'w-24 text-right'): array
    {
        return [
            'key' => 'actions',
            'label' => __('Actions'),
            'class' => $class,
        ];
    }

    /**
     * Obtiene los campos permitidos para ordenar en la tabla.
     *
     * @param array $columns
     * @return array
     */
    protected function getAllowedSorts(array $columns): array
    {
        return collect($columns)
            ->filter(fn($col) => array_key_exists('sort', $col))
            ->map(fn($col) => $col['sort'] === true ? $col['key'] : $col['sort'])
            ->values()
            ->toArray();
    }

    /**
     * Obtiene los campos permitidos para filtrar en la tabla.
     *
     * @param array $columns
     * @return array
     */
    protected function getAllowedFilters(array $columns): array
    {
        return collect($columns)
            ->filter(fn($col) => array_key_exists('filter', $col))
            ->map(fn($col) => $col['filter'] === true ? $col['key'] : $col['filter'])
            ->values()
            ->toArray();
    }

    /**
     * Obtiene el estado actual de la tabla (filtros, orden, paginación) a partir de la solicitud.
     *
     * @param Request $request
     * @return array
     */
    protected function getTableState(Request $request): array
    {
        return [
            'filter' => $request->input('filter', []),
            'sort' => $request->input('sort', ''),
            'perPage' => $request->input('perPage', ''),
        ];
    }

    /**
     * Obtiene la configuración de la tabla (columnas, orden, paginación).
     *
     * @param array $columns
     * @param string $defaultSort
     * @param int $defaultPerPage
     * @param array $perPageOptions
     * @return array
     */
    protected function getTableConfig(
        array $columns,
        string $defaultSort,
        int $defaultPerPage = 10,
        array $perPageOptions = [10, 25, 50, 100]
    ): array {
        return [
            'sorts' => collect($columns)
                ->filter(fn($col) => array_key_exists('sort', $col))
                ->pluck('key')
                ->values()
                ->toArray(),
            'filters' => collect($columns)
                ->filter(fn($col) => array_key_exists('filter', $col))
                ->pluck('key')
                ->values()
                ->toArray(),
            'defaultSort' => $defaultSort,
            'perPageOptions' => $perPageOptions,
            'defaultPerPage' => $defaultPerPage,
        ];
    }

    /**
     * Prepara las columnas para la vista eliminando las claves de ordenamiento y filtrado.
     *
     * @param array $columns
     * @return array
     */
    protected function prepareColumns(array $columns): array
    {
        return array_map(
            fn($col) => array_diff_key($col, array_flip(['sortable', 'filterable', 'sort', 'filter'])),
            $columns
        );
    }

    /**
     * Aplica paginación a una consulta de Eloquent utilizando los parámetros de la solicitud.
     *
     * @param QueryBuilder $query
     * @param Request $request
     * @param int $defaultPerPage
     * @return object
     */
    protected function paginateTable(QueryBuilder $query, Request $request, int $defaultPerPage = 10): object
    {
        $perPage = $request->input('perPage', $defaultPerPage);

        if ($perPage === 'all') {
            $perPage = $query->count() ?: 1000;
        }

        return $query->paginate($perPage)->appends($request->query());
    }
}
