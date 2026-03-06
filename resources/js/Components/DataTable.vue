<script setup>
import { ref, watch, computed, h } from 'vue';
import { router } from '@inertiajs/vue3';
import {
  FlexRender,
  getCoreRowModel,
  useVueTable,
} from '@tanstack/vue-table';
import { ChevronUp, ChevronDown, ChevronsUpDown, X, Columns, Loader2 } from 'lucide-vue-next';
import Dropdown from '@/Components/Dropdown.vue';

const props = defineProps({
  data: { type: Object, required: true },
  columns: { type: Array, required: true },
  filters: { type: Object, required: true },
  config: { type: Object, default: () => ({}) },
  only: { type: Array, default: () => [] },
  selectable: { type: Boolean, default: false },
  showColumnsToggle: { type: Boolean, default: false },
});

const emit = defineEmits(['selection-change']);

const isLoading = ref(false);

const checkboxClass = 'rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 dark:bg-gray-900 dark:border-gray-600';

const tableColumns = computed(() => {
    const cols = [...props.columns];
    if (props.selectable) {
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

// Estado local de filtros para manejo de inputs
const filterState = ref({ ...props.filters.filter });
const perPage = ref(
    new URLSearchParams(globalThis.location.search).get('perPage') === 'all'
        ? 'all'
        : (props.data.per_page || props.config?.defaultPerPage || 10)
);

// Sincronizar filtros si cambian externamente
watch(() => props.filters.filter, (newFilters) => {
    filterState.value = { ...newFilters };
});

let timeoutId;

const fetchTableData = (params, url = route(route().current(), route().params)) => {
    router.get(url, params, {
        preserveState: true,
        replace: true,
        preserveScroll: true,
        only: props.only,
        onBefore: () => { isLoading.value = true; },
        onFinish: () => { isLoading.value = false; }
    });
};

const handleFilterChange = (columnId, value) => {
    filterState.value = { ...filterState.value, [columnId]: value };
    
    if (!value) {
        delete filterState.value[columnId];
    }

    clearTimeout(timeoutId);
    timeoutId = setTimeout(() => {
        fetchTableData({ sort: props.filters.sort, filter: filterState.value, perPage: perPage.value });
    }, 300);
};

const handlePerPageChange = () => {
    fetchTableData({ sort: props.filters.sort, filter: filterState.value, perPage: perPage.value, page: 1 });
};

// Parsea una cadena de ordenamiento Spatie (ej. "-created_at")
const parseSortString = (sortStr) => {
  if (!sortStr) return [];
  return [{ id: sortStr.replace(/^-/, ''), desc: sortStr.startsWith('-') }];
};

// Estados de la tabla
const sorting = ref(parseSortString(props.filters.sort || props.config?.defaultSort || ''));
const columnVisibility = ref({});
const rowSelection = ref({});

watch(rowSelection, () => {
    // Emitimos las filas originales completas a la vista padre
    const selectedOriginalRows = table.getSelectedRowModel().rows.map(r => r.original);
    emit('selection-change', selectedOriginalRows);
}, { deep: true });

const table = useVueTable({
  get data() { return props.data.data; },
  get columns() { return tableColumns.value; },
  state: {
    get sorting() { return sorting.value; },
    get columnVisibility() { return columnVisibility.value; },
    get rowSelection() { return rowSelection.value; }
  },
  enableSortingRemoval: false,
  enableRowSelection: props.selectable,
  onRowSelectionChange: (updaterOrValue) => {
    rowSelection.value = typeof updaterOrValue === 'function' ? updaterOrValue(rowSelection.value) : updaterOrValue;
  },
  onColumnVisibilityChange: (updaterOrValue) => {
    columnVisibility.value = typeof updaterOrValue === 'function' ? updaterOrValue(columnVisibility.value) : updaterOrValue;
  },
  onSortingChange: (updaterOrValue) => {
    sorting.value = typeof updaterOrValue === 'function' ? updaterOrValue(sorting.value) : updaterOrValue;
    
    const sort = sorting.value[0];
    const prefix = sort?.desc ? '-' : '';
    const sortField = sort ? `${prefix}${sort.id}` : '';

    fetchTableData({ sort: sortField, filter: filterState.value, perPage: perPage.value });
  },
  manualSorting: true,
  manualPagination: true,
  manualFiltering: true,
  getCoreRowModel: getCoreRowModel(),
});

const changePage = (url) => {
  if (url) fetchTableData({}, url);
};
</script>

<template>
  <div>
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-4">
        <div class="flex-1 w-full sm:w-auto">
            <slot name="header-left"></slot>
        </div>
        <div class="flex-none flex items-center gap-4">
            <Dropdown v-if="showColumnsToggle" align="right" width="48" content-classes="p-2 bg-white dark:bg-gray-800" :close-on-content-click="false">
                <template #trigger>
                    <button class="inline-flex cursor-pointer items-center gap-2 rounded-md bg-white dark:bg-gray-800 px-3 py-2 text-sm font-semibold text-gray-900 dark:text-gray-100 shadow-sm ring-1 ring-inset ring-gray-300 dark:ring-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700">
                        <Columns class="h-4 w-4" />
                        {{ $t('Columns') }}
                    </button>
                </template>
                <template #content>
                    <label v-for="column in table.getAllLeafColumns().filter(c => c.getCanHide())" :key="column.id" class="flex items-center gap-2 px-2 py-1.5 text-sm hover:bg-gray-50 dark:hover:bg-gray-700 rounded cursor-pointer text-gray-700 dark:text-gray-300">
                        <input type="checkbox" :checked="column.getIsVisible()" @change="column.toggleVisibility()" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-600 dark:bg-gray-900 dark:border-gray-600" />
                        <span class="capitalize">{{ column.columnDef.meta?.label || column.id.replace(/_/g, ' ') }}</span>
                    </label>
                </template>
            </Dropdown>

            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                {{ $t('Per page:') }}
                <select
                    v-model="perPage"
                    @change="handlePerPageChange"
                    class="block rounded-md border-0 py-1.5 pl-3 pr-10 text-gray-900 dark:text-gray-100 ring-1 ring-inset ring-gray-300 dark:ring-gray-600 focus:ring-2 focus:ring-indigo-600 dark:focus:ring-indigo-500 sm:text-sm sm:leading-6 bg-white dark:bg-gray-800"
                >
                    <option v-for="option in (props.config?.perPageOptions || [10, 25, 50, 100])" :key="option" :value="option">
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
        <Loader2 class="h-8 w-8 animate-spin text-indigo-600 dark:text-indigo-400" />
      </div>

      <table class="min-w-full divide-y divide-gray-300 dark:divide-gray-600">
        <thead class="bg-gray-50 dark:bg-gray-700">
          <tr v-for="headerGroup in table.getHeaderGroups()" :key="headerGroup.id">
            <th
              v-for="header in headerGroup.headers"
              :key="header.id"
              class="px-3 py-3.5 text-left text-sm font-semibold text-gray-900 dark:text-gray-100 cursor-pointer select-none group align-top"
              :class="header.column.columnDef.meta?.class"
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
                  <input
                    type="text"
                    :value="filterState[header.column.id] || ''"
                    @input="handleFilterChange(header.column.id, $event.target.value)"
                    class="block w-full rounded-md border-0 py-1.5 pr-7 text-gray-900 dark:text-gray-100 shadow-sm ring-1 ring-inset placeholder:text-gray-400 dark:placeholder:text-gray-500 focus:ring-2 focus:ring-inset focus:ring-indigo-600 dark:focus:ring-indigo-500 dark:bg-gray-900 sm:text-xs sm:leading-6 font-normal"
                    :class="filterState[header.column.id] ? 'ring-indigo-500 dark:ring-indigo-400' : 'ring-gray-300 dark:ring-gray-600'"
                    :placeholder="$t('Filter...')"
                  />
                  <button
                    v-if="filterState[header.column.id]"
                    @click="handleFilterChange(header.column.id, '')"
                    class="absolute inset-y-0 right-0 flex items-center pr-1.5 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300"
                  >
                    <X class="w-3.5 h-3.5" />
                  </button>
                </div>
              </div>
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-gray-700 bg-white dark:bg-gray-800">
          <tr v-for="row in table.getRowModel().rows" :key="row.id" class="hover:bg-gray-50 dark:hover:bg-gray-700">
            <td
              v-for="cell in row.getVisibleCells()"
              :key="cell.id"
              class="whitespace-nowrap px-3 py-4 text-sm text-gray-500 dark:text-gray-400"
              :class="cell.column.columnDef.meta?.class"
            >
              <slot :name="`cell-${cell.column.id}`" :row="row.original" :value="cell.getValue()">
                <FlexRender :render="cell.column.columnDef.cell" :props="cell.getContext()" />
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
                link.active ? 'z-10 bg-indigo-600 dark:bg-indigo-500 text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 dark:focus-visible:outline-indigo-500' : 'text-gray-900 dark:text-gray-100 ring-1 ring-inset ring-gray-300 dark:ring-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700 focus:z-20 focus:outline-offset-0',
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
