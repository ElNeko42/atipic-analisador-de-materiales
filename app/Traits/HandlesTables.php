<?php

namespace App\Traits;

use Illuminate\Http\Request;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

trait HandlesTables
{

    /**
     * Formateador para columnas que contienen un listado de etiquetas (badges).
     * Devuelve una estructura que el frontend puede renderizar fácilmente.
     *
     * @param mixed $val Array de items o array asociativo ['label' => 'color']
     * @param string $emptyMessage Mensaje si el listado está vacío
     * @param string|null $defaultColor Color por defecto si no se especifica en el item
     * @return array
     */
    protected function formatBadges($val, string $emptyMessage = '', ?string $defaultColor = 'indigo'): array
    {
        $items = [];
        $rawItems = is_array($val) ? $val : [];

        foreach ($rawItems as $item) {
            $items[] = ['label' => (string) $item, 'color' => $defaultColor];
        }

        return [
            'type' => 'badges',
            'items' => $items,
            'emptyMessage' => $emptyMessage,
        ];
    }

    /**
     * Formateador estándar para columnas de fecha y hora.
     *
     * @param mixed $val
     * @return string|null
     */
    protected function formatDateTime($val): ?string
    {
        return $val instanceof \Carbon\Carbon || $val instanceof \DateTimeInterface
            ? $val->format('d/m/Y H:i')
            : $val;
    }

    /**
     * Formateador estándar para columnas de fecha (sin hora).
     *
     * @param mixed $val
     * @return string|null
     */
    protected function formatDate($val): ?string
    {
        return $val instanceof \Carbon\Carbon || $val instanceof \DateTimeInterface
            ? $val->format('d/m/Y')
            : $val;
    }

    /**
     * Devuelve una instancia de AllowedFilter configurada para rangos de fechas (separados por coma).
     *
     * @param string $field Nombre del campo en la base de datos
     * @param string|null $internalName Nombre del filtro en la URL (opcional)
     * @return AllowedFilter
     */
    protected function dateRangeFilter(string $field, ?string $internalName = null): AllowedFilter
    {
        return AllowedFilter::callback($internalName ?? $field, function ($query, $value) use ($field) {
            $val = is_array($value) ? implode(',', $value) : (string) $value;
            $dates = explode(',', $val);
            if (!empty($dates[0])) {
                $query->whereDate($field, '>=', $dates[0]);
            }
            if (!empty($dates[1])) {
                $query->whereDate($field, '<=', $dates[1]);
            }
        });
    }

    /**
     * Obtiene la configuración de la columna de acciones para el frontend.
     *
     * @param string $class
     * @return array
     */
    protected function actionsColumn(string $class = ''): array
    {
        return [
            'key' => 'actions',
            'label' => __('Actions'),
            'class' => $class,
            'sort' => false,
            'filter' => false,
            'notHidable' => true,
        ];
    }

    /**
     * Obtiene los campos permitidos para ordenamiento a partir de las columnas definidas.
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
     * Obtiene los filtros permitidos para una tabla a partir de las columnas definidas.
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
     * Obtiene el estado actual de filtros y ordenamiento desde la solicitud.
     * Usamos esto para preservar el estado en las respuestas de Inertia.
     *
     * @param Request $request
     * @return array
     */
    protected function getTableState(Request $request): array
    {
        return [
            'filter' => $request->input('filter', []),
            'sort' => $request->input('sort', ''),
        ];
    }

    /**
     * Genera el objeto de configuración para el componente DataTable en el frontend.
     *
     * @param string $defaultSort
     * @param mixed $defaultPerPage
     * @param array $perPageOptions
     * @param bool $selectable
     * @param bool $showColumnsToggle
     * @return array
     */
    protected function getTableConfig(
        string $defaultSort,
        mixed $defaultPerPage = 10,
        array $perPageOptions = [10, 25, 50, 100],
        bool $selectable = false,
        bool $showColumnsToggle = false,
    ): array {
        return [
            'defaultSort' => $defaultSort,
            'perPageOptions' => $perPageOptions,
            'defaultPerPage' => $defaultPerPage,
            'selectable' => $selectable,
            'showColumnsToggle' => $showColumnsToggle,
        ];
    }

    /**
     * Prepara las columnas en un formato adecuado para el plugin @tanstack/vue-table.
     *
     * @param array $columns
     * @return array
     */
    protected function prepareColumns(array $columns): array
    {
        return array_map(function ($col) {
            $prepared = [
                'id' => $col['key'],
                'header' => $col['label'],
                'enableSorting' => array_key_exists('sort', $col) && $col['sort'] !== false,
                'enableColumnFilter' => array_key_exists('filter', $col) && $col['filter'] !== false,
                'enableHiding' => !array_key_exists('notHidable', $col) || $col['notHidable'] !== true
            ];
            if ($col['key'] !== 'actions') {
                $prepared['accessorKey'] = $col['key'];
            }

            $meta = [];
            if (isset($col['class'])) {
                $meta['class'] = $col['class'];
            }
            if (isset($col['filterType']) || isset($col['filterOptions'])) {
                $meta['filter'] = [];
                if (isset($col['filterType'])) {
                    $meta['filter']['type'] = $col['filterType'];
                }
                if (isset($col['filterOptions'])) {
                    $meta['filter']['options'] = $col['filterOptions'];
                }
            }
            if (!empty($meta)) {
                $prepared['meta'] = $meta;
            }

            return $prepared;
        }, $columns);
    }

    /**
     * Pagina una consulta de tabla, respetando el parámetro 'perPage' y permitiendo la opción 'all'.
     * Si se provee el array de $columns, permite ejecutar transformaciones ('format') sobre los datos.
     *
     * @param array $columns
     * @param QueryBuilder $query
     * @param Request $request
     * @param mixed $defaultPerPage
     * @return object
     */
    protected function paginateTable(array $columns, QueryBuilder $query, Request $request, mixed $defaultPerPage = 10): object
    {
        $perPage = $request->input('perPage', $defaultPerPage);

        if ($perPage === 'all') {
            $perPage = 1000;
        } else {
            $perPage = is_numeric($perPage) ? min((int) $perPage, 100) : $defaultPerPage;
        }

        $paginator = $query->paginate($perPage)->appends($request->query());

        $paginator->through(function ($item) use ($columns) {
            $result = $item->toArray();
            foreach ($columns as $col) {
                if (isset($col['format']) && is_callable($col['format'])) {
                    $rawValue = data_get($item, $col['key']);
                    $formattedValue = call_user_func($col['format'], $rawValue, $item);
                    data_set($result, $col['key'], $formattedValue);
                }
            }

            return $result;
        });

        return $paginator;
    }
}
