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
     * @param string|null $pinned
     * @return array
     */
    protected function actionsColumn(string $class = '', ?string $pinned = 'right'): array
    {
        return [
            'key' => 'actions',
            'label' => __('Actions'),
            'class' => $class,
            'sort' => false,
            'filter' => false,
            'notHidable' => true,
            'pinned' => $pinned,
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
     * Construye las propiedades necesarias para renderizar una tabla con el componente DataTable en el frontend.
     *
     * @param Request $request
     * @param QueryBuilder $query
     * @param array $columns
     * @param array $options Configuración Opcional (defaultSort, selectable, showColumnsToggle, rowUrl...)
     * @return array
     */
    protected function buildTableProps(Request $request, QueryBuilder $query, array $columns, array $options = []): array
    {
        $defaultSort = $options['defaultSort'] ?? '';
        $defaultPerPage = $options['defaultPerPage'] ?? 10;

        return [
            'columns' => $this->prepareColumns($columns),
            'data' => $this->paginateTable(
                $columns,
                $query,
                $request,
                $defaultPerPage,
                $options['rowUrlResolver'] ?? null
            ),
            'filters' => $this->getTableState($request),
            'config' => $this->getTableConfig(
                $defaultSort,
                $defaultPerPage,
                $options['perPageOptions'] ?? [10, 25, 50, 100],
                $options['selectable'] ?? false,
                $options['showColumnsToggle'] ?? false
            ),
        ];
    }

    /**
     * Prepara las columnas en un formato adecuado para el plugin @tanstack/vue-table.
     *
     * @param array $columns
     * @return array
     */
    private function prepareColumns(array $columns): array
    {
        return array_map(function ($col) {
            $prepared = [
                'id' => $col['key'],
                'header' => $col['label'],
                'enableSorting' => array_key_exists('sort', $col) && $col['sort'] !== false,
                'enableColumnFilter' => array_key_exists('filter', $col) && $col['filter'] !== false,
                'enableHiding' => !array_key_exists('notHidable', $col) || $col['notHidable'] !== true,
                'hidden' => $col['hidden'] ?? false,
            ];
            if ($col['key'] !== 'actions') {
                $prepared['accessorKey'] = $col['key'];
            }

            $meta = [];
            if (isset($col['class'])) {
                $meta['class'] = $col['class'];
            }
            if (isset($col['pinned'])) {
                $meta['pinned'] = $col['pinned'];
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
     * Realiza la paginación de los resultados y aplica formateadores a las columnas según sea necesario.
     *
     * @param array $columns
     * @param QueryBuilder $query
     * @param Request $request
     * @param mixed $defaultPerPage
     * @param callable|null $rowUrlResolver
     * @return object
     */
    private function paginateTable(array $columns, QueryBuilder $query, Request $request, mixed $defaultPerPage = 10, ?callable $rowUrlResolver = null): object
    {
        $perPage = $request->input('perPage', $defaultPerPage);
        $perPage = $perPage === 'all' ? 1000 : (is_numeric($perPage) ? min((int) $perPage, 100) : $defaultPerPage);

        $paginator = $query->paginate($perPage)->appends($request->query());

        $formatters = array_filter($columns, fn($col) => isset($col['format']) && is_callable($col['format']));

        if (!empty($formatters) || $rowUrlResolver) {
            $paginator->through(function ($item) use ($formatters, $rowUrlResolver) {
                $result = $item->toArray();

                if ($rowUrlResolver && ($url = call_user_func($rowUrlResolver, $item))) {
                    $result['_row_url'] = $url;
                }

                foreach ($formatters as $col) {
                    $rawValue = data_get($item, $col['key']);
                    data_set($result, $col['key'], call_user_func($col['format'], $rawValue, $item));
                }

                return $result;
            });
        }

        return $paginator;
    }

    /**
     * Obtiene el estado actual de filtros y ordenamiento desde la solicitud.
     * Usamos esto para preservar el estado en las respuestas de Inertia.
     *
     * @param Request $request
     * @return array
     */
    private function getTableState(Request $request): array
    {
        $rawFilters = $request->input('filter', []);
        $mappedFilters = [];

        if (is_array($rawFilters)) {
            foreach ($rawFilters as $id => $value) {
                if ($value !== null && $value !== '') {
                    $mappedFilters[] = compact('id', 'value');
                }
            }
        }

        return [
            'filter' => $mappedFilters,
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
    private function getTableConfig(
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
}
