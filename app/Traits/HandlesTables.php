<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

trait HandlesTables
{
    /**
     * Build a paginated table response.
     *
     * @param Builder $query
     * @param Request $request
     * @param array $searchConfig Array of column configurations (e.g., ['name' => 'like', 'status' => '='])
     * @param string $defaultSort
     * @param string $defaultDirection
     * @return array
     */
    protected function buildTableData(
        Builder $query,
        Request $request,
        array $searchConfig = [],
        string $defaultSort = 'id',
        string $defaultDirection = 'asc',
        string $filterPrefix = '',
        string $perPageName = 'perPage',
        string $pageName = 'page',
        string $sortName = 'sort',
        string $directionName = 'direction'
    ): array {
        // Filtrado
        foreach ($searchConfig as $filterKey => $config) {
            $column = $config['column'] ?? $filterKey;
            $operator = $config['operator'] ?? '=';

            $inputKey = $filterPrefix . $filterKey;

            $query->when($request->input($inputKey), function ($q, $val) use ($column, $operator) {
                if ($operator === 'like') {
                    $q->where($column, 'like', "%{$val}%");
                } else {
                    $q->where($column, $operator, $val);
                }
            });
        }

        // Ordenación
        $sortField = $request->input($sortName, $defaultSort);
        $sortDirection = $request->input($directionName, $defaultDirection);
        $query->orderBy($sortField, $sortDirection);

        // Paginación
        $perPage = $request->input($perPageName, 10);
        if ($perPage === 'all') {
            $perPage = $query->count() ?: 1000;
        }

        $filterKeys = array_map(fn($col) => $filterPrefix . $col, array_keys($searchConfig));

        return [
            'items' => $query->paginate($perPage, ['*'], $pageName)->withQueryString(),
            'filters' => (object) array_merge(
                $request->only(array_merge($filterKeys, [$perPageName])),
                [
                    $sortName => $sortField,
                    $directionName => $sortDirection,
                ]
            ),
        ];
    }
}
