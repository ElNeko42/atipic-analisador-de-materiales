<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

trait HandlesTables
{
    /**
     * Get a default actions column configuration.
     *
     * @param string $class
     * @return array
     */
    protected function actionsColumn(string $class = 'w-24 text-right'): array
    {
        return [
            'key' => 'actions',
            'label' => __('Actions'),
            'sortable' => false,
            'filterable' => false,
            'class' => $class
        ];
    }

    /**
     * Build a paginated table response.
     *
     * @param Builder $query
     * @param Request $request
     * @param array $columns
     * @param string $defaultSort
     * @param string $defaultDirection
     * @param string $filterPrefix
     * @param string $perPageName
     * @param string $pageName
     * @param string $sortName
     * @param string $directionName
     * @return array
     */
    protected function buildTableData(
        Builder $query,
        Request $request,
        array $columns = [],
        string $defaultSort = 'id',
        string $defaultDirection = 'asc',
        string $filterPrefix = '',
        string $perPageName = 'perPage',
        string $pageName = 'page',
        string $sortName = 'sort',
        string $directionName = 'direction'
    ): array {
        $frontendColumns = [];
        $filterKeys = [];

        // Filtrado
        foreach ($columns as $column) {
            if ($column['filterable'] ?? false) {
                $inputKey = $filterPrefix . $column['key'];
                $filterKeys[] = $inputKey;

                $query->when($request->input($inputKey), function ($q, $val) use ($column) {
                    $dbColumn = $column['db_column'] ?? $column['key'];
                    $operator = $column['operator'] ?? '=';

                    if ($operator === 'like') {
                        $q->where($dbColumn, 'like', "%{$val}%");
                    } else {
                        $q->where($dbColumn, $operator, $val);
                    }
                });
            }

            unset($column['operator'], $column['db_column']);
            $frontendColumns[] = $column;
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

        return [
            'items' => $query->paginate($perPage, ['*'], $pageName)->withQueryString(),
            'filters' => (object) array_merge(
                $request->only(array_merge($filterKeys, [$perPageName])),
                [
                    $sortName => $sortField,
                    $directionName => $sortDirection,
                ]
            ),
            'columns' => $frontendColumns,
        ];
    }
}
