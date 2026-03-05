<script setup>
import { ref, watch, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { X, Loader2 } from 'lucide-vue-next';
import Pagination from '@/Components/Table/Pagination.vue';
import TableHeaderCellSort from '@/Components/Table/TableHeaderCellSort.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';

const props = defineProps({
    items: { type: Object, required: true },
    columns: { type: Array, required: true },
    config: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
    routeName: { type: String, required: true },
    routeParams: { type: Object, default: () => ({}) },
    deleteRoute: { type: String, default: null },
    deleteMessage: { type: String, default: 'Are you sure you want to delete this item?' },
    compact: { type: Boolean, default: false },
});

const perPageOptions = computed(() => props.config.perPageOptions || [10, 25, 50, 100]);
const defaultPerPage = computed(() => props.config.defaultPerPage || 10);

const configSorts = computed(() => props.config.sorts || []);
const configFilters = computed(() => props.config.filters || []);
const isSortable = (col) => configSorts.value.includes(col.key);
const isFilterable = (col) => configFilters.value.includes(col.key);

const isLoading = ref(false);
const confirmingDeletion = ref(false);
const itemToDelete = ref(null);

const currentSort = computed(() => {
    const sort = props.filters.sort || '';
    return sort.startsWith('-') ? sort.substring(1) : sort;
});
const currentDirection = computed(() => {
    const sort = props.filters.sort || '';
    return sort.startsWith('-') ? 'desc' : 'asc';
});

// Initialize search values from filter[key] params
const searchValues = ref({});
props.columns.forEach(col => {
    if (isFilterable(col)) {
        searchValues.value[col.key] = props.filters.filter?.[col.key] || '';
    }
});

const perPage = ref(props.filters.perPage || defaultPerPage.value);

const deleteItem = (id) => {
    itemToDelete.value = id;
    confirmingDeletion.value = true;
};

const confirmDeletion = () => {
    if (itemToDelete.value && props.deleteRoute) {
        router.delete(route(props.deleteRoute, itemToDelete.value), {
            onStart: () => isLoading.value = true,
            onSuccess: () => closeModal(),
            onFinish: () => {
                itemToDelete.value = null;
                isLoading.value = false;
            },
        });
    }
};

const closeModal = () => {
    confirmingDeletion.value = false;
};

const handlePageChange = (url) => {
    router.get(url, {}, { 
        preserveState: true, 
        preserveScroll: true,
        onStart: () => isLoading.value = true,
        onFinish: () => isLoading.value = false,
    });
};

// Build Spatie sort string: field + direction -> "field" or "-field"
let sortValue = props.filters.sort || '';

const handleSort = (field) => {
    if (currentSort.value === field) {
        sortValue = currentDirection.value === 'asc' ? `-${field}` : field;
    } else {
        sortValue = field;
    }
    applyFilters();
};

defineExpose({ deleteItem });

let timeout = null;
const applyFilters = () => {
    clearTimeout(timeout);
    timeout = setTimeout(() => {
        const query = {};

        // Build filter[key] params
        const filter = {};
        props.columns.forEach(col => {
            if (isFilterable(col) && searchValues.value[col.key]) {
                filter[col.key] = searchValues.value[col.key];
            }
        });
        if (Object.keys(filter).length) {
            query.filter = filter;
        }

        // Sort
        if (sortValue) {
            query.sort = sortValue;
        }

        // Per page
        if (perPage.value && perPage.value !== defaultPerPage.value) {
            query.perPage = perPage.value;
        }

        router.get(
            route(props.routeName, props.routeParams),
            query,
            {
                preserveState: true,
                replace: true,
                preserveScroll: true,
                onStart: () => isLoading.value = true,
                onFinish: () => isLoading.value = false,
            }
        );
    }, 300);
};

watch([searchValues, perPage], () => {
    applyFilters();
}, { deep: true });

watch(() => props.filters, (newFilters) => {
    // Sync sort value when filters change externally
    sortValue = newFilters.sort || '';
    
    // Sync search values
    props.columns.forEach(col => {
        if (isFilterable(col)) {
            searchValues.value[col.key] = newFilters.filter?.[col.key] || '';
        }
    });

    perPage.value = newFilters.perPage || defaultPerPage.value;
}, { deep: true });
</script>

<template>
    <div :class="['overflow-hidden bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg', compact ? 'shadow-none' : '']">
        <div :class="[compact ? 'p-2' : 'p-6', 'text-gray-900 dark:text-gray-100']">
            <div v-if="!compact" class="flex items-center justify-between gap-4 mb-4">
                <div>
                    <slot name="actions-top"></slot>
                </div>
                <div class="flex items-center gap-2">
                    <label for="perPage" class="text-sm font-medium text-gray-700 dark:text-gray-300">
                        {{ $t('Show') }}:
                    </label>
                    <select 
                        id="perPage"
                        v-model="perPage"
                        class="text-sm rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 px-3 py-1 cursor-pointer"
                    >
                        <option v-for="opt in perPageOptions" :key="opt" :value="opt">{{ opt }}</option>
                        <option value="all">{{ $t('All') }}</option>
                    </select>
                </div>
            </div>

            <div class="overflow-hidden border border-gray-100 dark:border-gray-700 rounded-lg relative">
                <!-- Loading Overlay -->
                <Transition
                    enter-active-class="transition ease-out duration-200"
                    enter-from-class="opacity-0"
                    enter-to-class="opacity-100"
                    leave-active-class="transition ease-in duration-200"
                    leave-from-class="opacity-100"
                    leave-to-class="opacity-0"
                >
                    <div v-if="isLoading" class="absolute inset-0 z-10 flex items-center justify-center bg-white/50 dark:bg-gray-800/50 backdrop-blur-[1px]">
                        <div class="flex flex-col items-center gap-2 p-4 bg-white dark:bg-gray-900 rounded-lg shadow-xl border border-gray-100 dark:border-gray-700">
                            <Loader2 class="w-8 h-8 text-indigo-500 animate-spin" />
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $t('Loading...') }}</span>
                        </div>
                    </div>
                </Transition>

                <table class="w-full table-fixed divide-y divide-gray-200 dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-900 text-nowrap">
                        <tr>
                            <template v-for="col in columns" :key="col.key">
                                <TableHeaderCellSort 
                                    v-if="isSortable(col)"
                                    :class="[col.class || '', compact ? 'px-3 py-2' : '']"
                                    :label="col.label" 
                                    :field="col.key" 
                                    :current-sort="currentSort" 
                                    :current-direction="currentDirection"
                                    @sort="handleSort"
                                />
                                <th v-else :class="['px-6 py-3 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider', col.class || '', compact ? 'px-3 py-2' : '']">
                                    {{ col.label }}
                                </th>
                            </template>
                        </tr>
                        <!-- Filter Row -->
                        <tr class="bg-white dark:bg-gray-800">
                            <td v-for="col in columns" :key="'filter-'+col.key" :class="[compact ? 'px-3 py-1' : 'px-6 py-1']">
                                <template v-if="isFilterable(col)">
                                    <label class="sr-only">{{ $t('Filter by') }} {{ col.label }}</label>
                                    
                                    <!-- Select Filter -->
                                    <select
                                        v-if="col.filterType === 'select'"
                                        v-model="searchValues[col.key]"
                                        class="w-full text-xs rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 px-2 py-1 cursor-pointer"
                                    >
                                        <option value="">{{ $t('All') }}</option>
                                        <option v-for="option in col.filterOptions" :key="option.value" :value="option.value">
                                            {{ option.label }}
                                        </option>
                                    </select>

                                    <!-- Text Filter (Default) -->
                                    <div v-else class="relative group">
                                        <input                                             
                                            v-model="searchValues[col.key]"
                                            type="text" 
                                            :class="[
                                                'w-full text-xs rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-1 px-1.5 transition-colors',
                                                searchValues[col.key] 
                                                    ? 'border-indigo-500 dark:border-indigo-400 bg-indigo-50/50 dark:bg-indigo-900/20' 
                                                    : 'border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300'
                                            ]"
                                            :title="$t('Filter by') + ' ' + col.label"
                                            :placeholder="$t('Filter by') + ' ' + col.label"
                                        >
                                        <button 
                                            v-if="searchValues[col.key]"
                                            @click="searchValues[col.key] = ''"
                                            class="absolute right-0 top-1/2 -translate-y-1/2 translate-x-1/2 flex items-center justify-center w-5 h-5 rounded-full bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-400 hover:text-gray-600 dark:hover:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 transition-all cursor-pointer z-10 shadow-sm"
                                            :title="$t('Clear filter')"
                                        >
                                            <X class="w-3 h-3" />
                                        </button>
                                    </div>
                                </template>
                            </td>
                        </tr>
                    </thead>
                    <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                        <tr v-for="item in items.data" :key="item.id" class="hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                            <td v-for="col in columns" :key="'data-'+col.key" :class="['text-sm text-gray-900 dark:text-gray-100 truncate', col.class || '', compact ? 'px-3 py-2' : 'px-6 py-4']" :title="col.key !== 'actions' ? item[col.key] : ''">
                                <template v-if="col.key === 'actions'">
                                    <div class="flex justify-end gap-3">
                                        <slot name="actions" :item="item"></slot>
                                    </div>
                                </template>
                                <template v-else>
                                    <slot :name="'cell-'+col.key" :item="item">
                                        {{ item[col.key] }}
                                    </slot>
                                </template>
                            </td>
                        </tr>
                        <tr v-if="items.data.length === 0">
                            <td :colspan="columns.length" :class="['text-center text-gray-500 dark:text-gray-400', compact ? 'py-5' : 'py-10']">
                                {{ $t('No records found.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div :class="['flex items-center', compact ? 'mt-2' : 'mt-4', 'justify-between']">
                <div v-if="items.total !== undefined" class="text-sm text-gray-500 dark:text-gray-400">
                    <span v-if="items.data.length > 0">
                        {{ $t('Showing :from to :to of :total entries', { from: items.from, to: items.to, total: items.total }) }}
                    </span>
                    <span v-else>
                        {{ $t(':total entries', { total: items.total }) }}
                    </span>
                </div>
                <Pagination :links="items.links" :compact="compact" @page-change="handlePageChange" />
            </div>
        </div>
    </div>

    <!-- Confirmation Modal -->
    <ConfirmationModal
        :show="confirmingDeletion"
        :title="$t('Confirm Deletion')"
        :message="$t(deleteMessage)"
        :confirm-text="$t('Delete')"
        :cancel-text="$t('Cancel')"
        @close="closeModal"
        @confirm="confirmDeletion"
    />
</template>
