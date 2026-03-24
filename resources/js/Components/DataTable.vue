<script setup>
import { ref, watch, computed, h, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';
import {
  FlexRender,
  getCoreRowModel,
  useVueTable,
} from '@tanstack/vue-table';
import { ChevronUp, ChevronDown, ChevronsUpDown, X, Columns, Loader2 } from 'lucide-vue-next';
import Dropdown from '@/Components/Dropdown.vue';

const props = defineProps({
  columns: {
    type: Array,
    required: true
  },
  data: {
    type: Object,
    required: true
  },
  filters: {
    type: Object,
    required: true
  },
  config: {
    type: Object,
    required: true
  }
});

const emit = defineEmits(['selection-change']);
const isLoading = ref(false);
const checkboxClass = 'rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 dark:bg-gray-900 dark:border-gray-600';
const tableColumns = computed(() => {
    const cols = [...props.columns];
    if (props.config.selectable) {
        cols.unshift({
            id: 'selection',
            header: ({ table }) => h('input', {
                type: 'checkbox',
                checked: table.getIsAllRowsSelected(),
                indeterminate: table.getIsSomeRowsSelected(),
                onChange: table.getToggleAllRowsSelectedHandler(),
                class: checkboxClass
            }),
            cell: ({ row }) => h('input', {
                type: 'checkbox',
                checked: row.getIsSelected(),
                disabled: !row.getCanSelect(),
                onChange: row.getToggleSelectedHandler(),
                class: checkboxClass
            }),
            enableSorting: false,
            enableHiding: false,
        });
    }
    return cols;
});

// Filtros nativos de TanStack preparados desde backend
const columnFilters = ref([...(props.filters.filter || [])]);

const perPage = ref(
    new URLSearchParams(globalThis.location.search).get('perPage') === 'all'
        ? 'all'
        : (props.data.per_page || props.config.defaultPerPage)
);

// Sincronizar filtros si cambian externamente
watch(() => props.filters.filter, (newFilters) => {
    columnFilters.value = [...(newFilters || [])];
}, { deep: true });

const getFilterRecord = (filters) => {
    const record = {};
    filters.forEach(f => {
        if (f.value !== undefined && f.value !== null && f.value !== '') {
            record[f.id] = f.value;
        }
    });
    return record;
};

// Limpiar selección de filas cuando cambien los datos (ej: cambio de página o nuevos filtros)
watch(() => props.data.data, () => {
    rowSelection.value = {};
}, { deep: true });

let timeoutId;

onUnmounted(() => {
    if (timeoutId) clearTimeout(timeoutId);
});

const fetchTableData = (params, url = route(route().current(), route().params)) => {
    router.get(url, params, {
        preserveState: true,
        replace: true,
        preserveScroll: true,
        only: ['data', 'filters'],
        onBefore: () => { isLoading.value = true; },
        onFinish: () => { isLoading.value = false; }
    });
};

const updateDateRange = (column, index, value) => {
    const currentFilter = column.getFilterValue() || '';
    let parts = currentFilter.split(',');
    if (parts.length < 2) parts = ['', ''];
    parts[index] = value;
    
    const newValue = (!parts[0] && !parts[1]) ? undefined : parts.join(',');
    column.setFilterValue(newValue);
};

const handlePerPageChange = () => {
    fetchTableData({ sort: props.filters.sort, filter: getFilterRecord(columnFilters.value), perPage: perPage.value, page: 1 });
};

// Parsea una cadena de ordenamiento Spatie (ej. "-created_at,name") a SortingState
const parseSortString = (sortStr) => {
  if (!sortStr) return [];
  return sortStr.split(',').map(s => ({
      id: s.replace(/^-/, ''),
      desc: s.startsWith('-')
  }));
};

// Estados de la tabla
const columnVisibility = ref(
  props.columns.reduce((acc, col) => {
    if (col.hidden) {
      acc[col.id] = false;
    }
    return acc;
  }, {})
);

const columnPinning = ref({
  left: [
    ...(props.config.selectable ? ['selection'] : []),
    ...props.columns.filter(c => c.meta?.pinned === 'left').map(c => c.id)
  ],
  right: props.columns.filter(c => c.meta?.pinned === 'right').map(c => c.id),
});

const sorting = ref(parseSortString(props.filters.sort || props.config.defaultSort));
const rowSelection = ref({});

watch(rowSelection, () => {
    const selectedOriginalRows = table.getSelectedRowModel().rows.map(r => r.original);
    emit('selection-change', selectedOriginalRows);
}, { deep: true });

const table = useVueTable({
  get data() { return props.data.data; },
  get columns() { return tableColumns.value; },
  state: {
    get sorting() { return sorting.value; },
    get columnVisibility() { return columnVisibility.value; },
    get rowSelection() { return rowSelection.value; },
    get columnFilters() { return columnFilters.value; },
    get columnPinning() { return columnPinning.value; }
  },
  enablePinning: true,
  enableMultiSort: true,
  enableSortingRemoval: false,
  enableRowSelection: props.config.selectable,
  onRowSelectionChange: (updaterOrValue) => {
    rowSelection.value = typeof updaterOrValue === 'function' ? updaterOrValue(rowSelection.value) : updaterOrValue;
  },
  onColumnVisibilityChange: (updaterOrValue) => {
    columnVisibility.value = typeof updaterOrValue === 'function' ? updaterOrValue(columnVisibility.value) : updaterOrValue;
  },
  onColumnFiltersChange: (updaterOrValue) => {
    columnFilters.value = typeof updaterOrValue === 'function' ? updaterOrValue(columnFilters.value) : updaterOrValue;
    
    clearTimeout(timeoutId);
    timeoutId = setTimeout(() => {
        const sortField = sorting.value.map(s => `${s.desc ? '-' : ''}${s.id}`).join(',');
        
        fetchTableData({ sort: sortField || props.filters.sort, filter: getFilterRecord(columnFilters.value), perPage: perPage.value, page: 1 });
    }, 300);
  },
  onSortingChange: (updaterOrValue) => {
    sorting.value = typeof updaterOrValue === 'function' ? updaterOrValue(sorting.value) : updaterOrValue;
    
    const sortField = sorting.value.map(s => `${s.desc ? '-' : ''}${s.id}`).join(',');

    fetchTableData({ sort: sortField, filter: getFilterRecord(columnFilters.value), perPage: perPage.value, page: 1 });
  },
  manualSorting: true,
  manualPagination: true,
  manualFiltering: true,
  getRowId: (row, index) => row.id ? String(row.id) : String(index),
  getCoreRowModel: getCoreRowModel(),
});

const changePage = (url) => {
  if (url) {
      const urlObj = new URL(url, window.location.origin);
      const page = urlObj.searchParams.get('page');
      
      fetchTableData({ 
        sort: props.filters.sort, 
        filter: getFilterRecord(columnFilters.value), 
        perPage: perPage.value, 
        page: page || 1 
      });
  }
};

const handleRowClick = (event, rowOriginal) => {
  if (!rowOriginal._row_url) return;
  const target = event.target;
  const interactiveTags = ['BUTTON', 'A', 'INPUT', 'SELECT', 'TEXTAREA', 'LABEL'];
  
  if (target.closest(interactiveTags.join(', '))) {
      return; 
  }
  router.visit(rowOriginal._row_url);
};

const getBadgeData = (value) => {
  if (value && typeof value === 'object' && value.type === 'badges') {
    return value;
  }
  return null;
};
</script>

<template>
  <div>
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-4">
        <div class="flex-1 w-full sm:w-auto">
            <slot name="header-left"></slot>
        </div>
        <div class="flex-none flex items-center gap-4">
            <Dropdown v-if="props.config.showColumnsToggle" align="right" width="48" content-classes="p-2 bg-white dark:bg-gray-800" :close-on-content-click="false">
                <template #trigger>
                    <button class="inline-flex cursor-pointer items-center gap-2 rounded-md bg-white dark:bg-gray-800 px-3 py-2 text-sm font-semibold text-gray-900 dark:text-gray-100 shadow-sm ring-1 ring-inset ring-gray-300 dark:ring-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700">
                        <Columns class="h-4 w-4" />
                        {{ $t('Columns') }}
                    </button>
                </template>
                <template #content>
                    <label v-for="column in table.getAllLeafColumns().filter(c => c.getCanHide())" :key="column.id" class="flex items-center gap-2 px-2 py-1.5 text-sm hover:bg-gray-50 dark:hover:bg-gray-700 rounded cursor-pointer text-gray-700 dark:text-gray-300">
                        <input type="checkbox" :checked="column.getIsVisible()" @change="column.toggleVisibility()" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-600 dark:bg-gray-900 dark:border-gray-600" />
                        <span>{{ column.columnDef.header }}</span>
                    </label>
                </template>
            </Dropdown>

            <label v-if="props.config.perPageOptions.length > 0" class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                {{ $t('Per page:') }}
                <select
                    v-model="perPage"
                    @change="handlePerPageChange"
                    class="block rounded-md border-0 py-1.5 pl-3 pr-10 text-gray-900 dark:text-gray-100 ring-1 ring-inset ring-gray-300 dark:ring-gray-600 focus:ring-2 focus:ring-indigo-600 dark:focus:ring-indigo-500 sm:text-sm sm:leading-6 bg-white dark:bg-gray-800"
                >
                    <option v-for="option in (props.config.perPageOptions)" :key="option" :value="option">
                        {{ option }}
                    </option>
                    <option value="all">{{ $t('All') }}</option>
                </select>
            </label>
        </div>
    </div>
    <div class="relative overflow-x-auto ring-1 ring-gray-200 dark:ring-gray-700 sm:rounded-lg bg-white dark:bg-gray-800">
      <!-- Loading Overlay -->
      <div v-if="isLoading" class="absolute inset-0 z-10 flex items-center justify-center bg-white/50 dark:bg-gray-900/50 backdrop-blur-[1px]">
        <Loader2 class="h-12 w-12 animate-spin text-indigo-600 dark:text-indigo-400" />
      </div>

      <table class="min-w-full divide-y divide-gray-300 dark:divide-gray-600">
        <thead class="bg-gray-50 dark:bg-gray-700">
          <tr v-for="headerGroup in table.getHeaderGroups()" :key="headerGroup.id">
            <th
              v-for="header in headerGroup.headers"
              :key="header.id"
              class="px-3 py-3.5 text-left text-sm font-semibold text-gray-900 dark:text-gray-100 cursor-pointer select-none group align-top"
              :style="{
                left: header.column.getIsPinned() === 'left' ? `${header.column.getStart('left')}px` : undefined,
                right: header.column.getIsPinned() === 'right' ? `${header.column.getAfter('right')}px` : undefined,
              }"
              :class="[
                header.column.columnDef.meta?.class,
                header.column.getIsPinned() === 'left' ? 'sticky z-20 bg-gray-50 dark:bg-gray-700 shadow-[inset_-1px_0_0_0_rgb(229,231,235)] dark:shadow-[inset_-1px_0_0_0_rgb(75,85,99)]' : '',
                header.column.getIsPinned() === 'right' ? 'sticky z-20 bg-gray-50 dark:bg-gray-700 shadow-[inset_1px_0_0_0_rgb(229,231,235)] dark:shadow-[inset_1px_0_0_0_rgb(75,85,99)]' : ''
              ]"
              @click="header.column.getToggleSortingHandler()?.($event)"
            >
              <div class="flex flex-col gap-2">
                <div class="flex items-center gap-1">
                  <FlexRender :render="header.column.columnDef.header" :props="header.getContext()" />
                  <span v-if="header.column.getCanSort()">
                    <ChevronUp v-if="header.column.getIsSorted() === 'asc'" class="w-4 h-4 text-gray-500 dark:text-gray-400" />
                    <ChevronDown v-else-if="header.column.getIsSorted() === 'desc'" class="w-4 h-4 text-gray-500 dark:text-gray-400" />
                    <ChevronsUpDown v-else class="w-4 h-4 text-gray-300 group-hover:text-gray-400 dark:text-gray-500 dark:group-hover:text-gray-300 opacity-0 group-hover:opacity-100 transition-opacity" />
                  </span>
                </div>
                <div v-if="header.column.getCanFilter()" @click.stop class="mt-1 relative">
                  <!-- Default Text Input -->
                  <template v-if="!header.column.columnDef.meta?.filter?.type || header.column.columnDef.meta?.filter?.type === 'text'">
                    <input
                      type="text"
                      :value="header.column.getFilterValue() || ''"
                      @input="header.column.setFilterValue($event.target.value)"
                      class="block w-full rounded-md border-0 py-1.5 pr-7 text-gray-900 dark:text-gray-100 shadow-sm ring-1 ring-inset placeholder:text-gray-400 dark:placeholder:text-gray-500 focus:ring-2 focus:ring-inset focus:ring-indigo-600 dark:focus:ring-indigo-500 dark:bg-gray-900 sm:text-xs sm:leading-6 font-normal"
                      :class="header.column.getFilterValue() ? 'ring-indigo-500 dark:ring-indigo-400' : 'ring-gray-300 dark:ring-gray-600'"
                      :placeholder="$t('Filter...')"
                    />
                    <button
                      v-if="header.column.getFilterValue()"
                      @click="header.column.setFilterValue(undefined)"
                      class="absolute inset-y-0 right-0 flex items-center pr-1.5 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300"
                    >
                      <X class="w-3.5 h-3.5" />
                    </button>
                  </template>

                  <!-- Select Input -->
                  <template v-else-if="header.column.columnDef.meta?.filter?.type === 'select' || header.column.columnDef.meta?.filter?.type === 'boolean'">
                    <select
                      :value="header.column.getFilterValue() || ''"
                      @change="header.column.setFilterValue($event.target.value)"
                      class="block w-full rounded-md border-0 py-1.5 pl-3 pr-8 text-gray-900 dark:text-gray-100 shadow-sm ring-1 ring-inset focus:ring-2 focus:ring-inset focus:ring-indigo-600 dark:focus:ring-indigo-500 dark:bg-gray-900 sm:text-xs sm:leading-6 font-normal appearance-none cursor-pointer"
                      :class="header.column.getFilterValue() ? 'ring-indigo-500 dark:ring-indigo-400' : 'ring-gray-300 dark:ring-gray-600'"
                    >
                      <option value="">{{ $t('All') }}</option>
                      <template v-if="header.column.columnDef.meta?.filter?.type === 'select'">
                        <option v-for="(label, val) in header.column.columnDef.meta?.filter?.options" :key="val" :value="val">{{ label }}</option>
                      </template>
                      <template v-else-if="header.column.columnDef.meta?.filter?.type === 'boolean'">
                        <option value="1">{{ $t('Yes') }}</option>
                        <option value="0">{{ $t('No') }}</option>
                      </template>
                    </select>
                  </template>

                  <!-- Date Input -->
                  <template v-else-if="header.column.columnDef.meta?.filter?.type === 'date'">
                    <input
                      type="date"
                      :value="header.column.getFilterValue() || ''"
                      @input="header.column.setFilterValue($event.target.value)"
                      class="block w-full rounded-md border-0 py-1.5 text-gray-900 dark:text-gray-100 shadow-sm ring-1 ring-inset placeholder:text-gray-400 dark:placeholder:text-gray-500 focus:ring-2 focus:ring-inset focus:ring-indigo-600 dark:focus:ring-indigo-500 dark:bg-gray-900 sm:text-xs sm:leading-6 font-normal"
                      :class="header.column.getFilterValue() ? 'ring-indigo-500 dark:ring-indigo-400' : 'ring-gray-300 dark:ring-gray-600'"
                    />
                  </template>

                  <!-- Date Range Input -->
                  <template v-else-if="header.column.columnDef.meta?.filter?.type === 'daterange'">
                    <div class="flex flex-col gap-1 relative">
                      <input
                        type="date"
                        :value="( (header.column.getFilterValue() || '').split(',')[0] || '')"
                        @input="updateDateRange(header.column, 0, $event.target.value)"
                        class="block w-full rounded-md border-0 py-1 text-gray-900 dark:text-gray-100 shadow-sm ring-1 ring-inset focus:ring-2 focus:ring-inset focus:ring-indigo-600 dark:focus:ring-indigo-500 dark:bg-gray-900 sm:text-xs font-normal"
                        :class="header.column.getFilterValue() ? 'ring-indigo-500 dark:ring-indigo-400' : 'ring-gray-300 dark:ring-gray-600'"
                      />
                      <input
                        type="date"
                        :value="( (header.column.getFilterValue() || '').split(',')[1] || '')"
                        @input="updateDateRange(header.column, 1, $event.target.value)"
                        class="block w-full rounded-md border-0 py-1 text-gray-900 dark:text-gray-100 shadow-sm ring-1 ring-inset focus:ring-2 focus:ring-inset focus:ring-indigo-600 dark:focus:ring-indigo-500 dark:bg-gray-900 sm:text-xs font-normal"
                        :class="header.column.getFilterValue() ? 'ring-indigo-500 dark:ring-indigo-400' : 'ring-gray-300 dark:ring-gray-600'"
                      />
                    </div>
                  </template>
                </div>
              </div>
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-gray-700 bg-white dark:bg-gray-800">
          <tr 
            v-for="row in table.getRowModel().rows" 
            :key="row.id" 
            class="group"
            :class="[
              row.original._row_url ? 'cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-600 transition-colors duration-150' : 'hover:bg-gray-50 dark:hover:bg-gray-700'
            ]"
            @dblclick="handleRowClick($event, row.original)"
          >
            <td
              v-for="cell in row.getVisibleCells()"
              :key="cell.id"
              class="whitespace-nowrap px-3 py-4 text-sm text-gray-500 dark:text-gray-400 group-hover:bg-gray-50 dark:group-hover:bg-gray-700"
              :style="{
                left: cell.column.getIsPinned() === 'left' ? `${cell.column.getStart('left')}px` : undefined,
                right: cell.column.getIsPinned() === 'right' ? `${cell.column.getAfter('right')}px` : undefined,
              }"
              :class="[
                cell.column.columnDef.meta?.class,
                cell.column.getIsPinned() === 'left' ? 'sticky z-10 bg-white dark:bg-gray-800 shadow-[inset_-1px_0_0_0_rgb(229,231,235)] dark:shadow-[inset_-1px_0_0_0_rgb(75,85,99)]' : '',
                cell.column.getIsPinned() === 'right' ? 'sticky z-10 bg-white dark:bg-gray-800 shadow-[inset_1px_0_0_0_rgb(229,231,235)] dark:shadow-[inset_1px_0_0_0_rgb(75,85,99)]' : ''
              ]"
            >
              <slot :name="`cell-${cell.column.id}`" :row="row.original" :value="cell.getValue()">
                <!-- Badge Auto-rendering logic -->
                <template v-if="getBadgeData(cell.getValue())">
                  <div v-if="getBadgeData(cell.getValue())?.items?.length" class="flex flex-wrap gap-1 max-w-xs">
                    <span 
                      v-for="(item, idx) in getBadgeData(cell.getValue()).items" 
                      :key="idx"
                      :class="[
                        'inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset',
                        item.color === 'green' ? 'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-400/10 dark:text-green-400 dark:ring-green-500/20' : '',
                        item.color === 'blue' ? 'bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-400/10 dark:text-blue-400 dark:ring-blue-500/20' : '',
                        item.color === 'indigo' ? 'bg-indigo-50 text-indigo-700 ring-indigo-600/20 dark:bg-indigo-400/10 dark:text-indigo-400 dark:ring-indigo-500/20' : '',
                        item.color === 'gray' ? 'bg-gray-50 text-gray-600 ring-gray-500/10 dark:bg-gray-400/10 dark:text-gray-400 dark:ring-gray-500/20' : '',
                        item.color === 'red' ? 'bg-red-50 text-red-700 ring-red-600/10 dark:bg-red-400/10 dark:text-red-400 dark:ring-red-500/20' : '',
                        item.color === 'yellow' ? 'bg-yellow-50 text-yellow-800 ring-yellow-600/20 dark:bg-yellow-400/10 dark:text-yellow-500 dark:ring-yellow-500/20' : '',
                      ]"
                    >
                      {{ item.label }}
                    </span>
                  </div>
                  <span v-else class="text-xs text-gray-400 dark:text-gray-500 italic">
                    {{ getBadgeData(cell.getValue())?.emptyMessage }}
                  </span>
                </template>
                <template v-else>
                  <FlexRender :render="cell.column.columnDef.cell" :props="cell.getContext()" />
                </template>
              </slot>
            </td>
          </tr>
          <tr v-if="data.data.length === 0">
            <td :colspan="table.getVisibleLeafColumns().length" class="px-3 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
              {{ $t('No records available.') }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <div v-if="data.total > 0" class="flex items-center justify-between px-4 py-3 sm:px-6 mt-4">
      <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between">
        <div>
          <p class="text-sm text-gray-700 dark:text-gray-300">
             {{ $t('Showing :from to :to of :total results', { from: String(data.from), to: String(data.to), total: String(data.total) }) }}
          </p>
        </div>
        <div v-if="data.links.length > 3">
          <nav class="isolate inline-flex -space-x-px rounded-md shadow-sm" aria-label="Pagination">
            <button
              v-for="(link, i) in data.links"
              :key="i"
              @click="changePage(link.url)"
              :disabled="!link.url || link.active"
              v-html="link.label"
              class="relative inline-flex items-center px-4 py-2 text-sm font-semibold"
              :class="[
                link.active ? 'z-10 bg-indigo-600 dark:bg-indigo-500 text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 dark:focus-visible:outline-indigo-500' : 'text-gray-900 dark:text-gray-100 ring-1 ring-inset ring-gray-300 dark:ring-gray-600 hover:bg-gray-300 dark:hover:bg-gray-700 focus:z-20 focus:outline-offset-0 cursor-pointer',
                i === 0 ? 'rounded-l-md' : '',
                i === data.links.length - 1 ? 'rounded-r-md' : '',
                !link.url ? 'opacity-50 cursor-not-allowed' : ''
              ]"
            ></button>
          </nav>
        </div>
      </div>
    </div>
  </div>
</template>
