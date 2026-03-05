<?php

namespace App\Traits;

use Illuminate\Http\Request;
use Spatie\QueryBuilder\QueryBuilder;

trait HandlesTables
{
    protected function actionsColumn(string $class = 'w-24 text-right'): array
    {
        return [
            'key' => 'actions',
            'label' => __('Actions'),
            'class' => $class,
        ];
    }

    protected function getAllowedSorts(array $columns): array
    {
        return collect($columns)
            ->filter(fn($col) => array_key_exists('sort', $col))
            ->map(fn($col) => $col['sort'] === true ? $col['key'] : $col['sort'])
            ->values()
            ->toArray();
    }

    protected function getAllowedFilters(array $columns): array
    {
        return collect($columns)
            ->filter(fn($col) => array_key_exists('filter', $col))
            ->map(fn($col) => $col['filter'] === true ? $col['key'] : $col['filter'])
            ->values()
            ->toArray();
    }

    protected function getTableState(Request $request): array
    {
        return [
            'filter' => $request->input('filter', []),
            'sort' => $request->input('sort', ''),
            'perPage' => $request->input('perPage', ''),
        ];
    }

    protected function getTableConfig(
        array $columns,
        string $defaultSort,
        array $perPageOptions = [10, 25, 50, 100],
        int $defaultPerPage = 10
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

    protected function prepareColumns(array $columns): array
    {
        return array_map(
            fn($col) => array_diff_key($col, array_flip(['sortable', 'filterable', 'sort', 'filter'])),
            $columns
        );
    }

    protected function paginateTable(QueryBuilder $query, Request $request, int $defaultPerPage = 10): object
    {
        $perPage = $request->input('perPage', $defaultPerPage);

        if ($perPage === 'all') {
            $perPage = $query->count() ?: 1000;
        }

        return $query->paginate($perPage)->appends($request->query());
    }
}
