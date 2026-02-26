<script setup>
import { ref, watch, useSlots } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { X, Loader2 } from 'lucide-vue-next';
import Pagination from '@/Components/Table/Pagination.vue';
import TableHeaderCellSort from '@/Components/Table/TableHeaderCellSort.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';

const props = defineProps({
    items: { type: Object, required: true },
    columns: { type: Array, required: true },
    filters: { type: Object, default: () => ({}) },
    routeName: { type: String, required: true },
    routeParams: { type: Object, default: () => ({}) },
    deleteRoute: { type: String, default: null },
    deleteMessage: { type: String, default: 'Are you sure you want to delete this item?' },
    compact: { type: Boolean, default: false },
    perPageName: { type: String, default: 'perPage' },
    sortName: { type: String, default: 'sort' },
    directionName: { type: String, default: 'direction' },
    filterPrefix: { type: String, default: '' },
});

const page = usePage();
const __ = (key) => page.props.translations[key] || key;
const slots = useSlots();

const localFilters = ref(props.filters || {});
const isLoading = ref(false);

const confirmingDeletion = ref(false);
const itemToDelete = ref(null);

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

const handleSort = (field, direction) => {
    localFilters.value[props.sortName] = field;
    localFilters.value[props.directionName] = direction;
    handleFilter();
}

defineExpose({ deleteItem });

// Initialize search values from filters
const searchValues = ref({});
props.columns.forEach(col => {
    if (col.filterable) {
        const filterKey = props.filterPrefix + col.key;
        searchValues.value[col.key] = localFilters.value[filterKey] || '';
    }
});

const perPage = ref(localFilters.value[props.perPageName] || 10);

let timeout = null;
const handleFilter = () => {
    clearTimeout(timeout);
    timeout = setTimeout(() => {
        const query = {
            ...props.filters,
        };
        
        props.columns.forEach(col => {
            if (col.filterable) {
                const filterKey = props.filterPrefix + col.key;
                query[filterKey] = searchValues.value[col.key];
            }
        });
        
        query[props.sortName] = localFilters.value[props.sortName];
        query[props.directionName] = localFilters.value[props.directionName];
        query[props.perPageName] = perPage.value;
        
        // Remove undefined/null/empty
        Object.keys(query).forEach(key => (query[key] == null || query[key] === '') && delete query[key]);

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
    handleFilter();
}, { deep: true });

watch(() => props.filters, (newFilters) => {
    localFilters.value = newFilters;
}, { deep: true });
</script>

<template>
    <div :class="['overflow-hidden bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg', compact ? 'shadow-none' : '']">
        <div :class="[compact ? 'p-2' : 'p-6', 'text-gray-900 dark:text-gray-100']">
            <div v-if="!compact" class="flex items-center justify-end gap-4 mb-4">
                <div class="flex items-center gap-2">
                    <label for="perPage" class="text-sm font-medium text-gray-700 dark:text-gray-300">
                        {{ __('Show') }}:
                    </label>
                    <select 
                        id="perPage"
                        v-model="perPage"
                        class="text-sm rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 px-3 py-1 cursor-pointer"
                    >
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                        <option value="all">{{ __('All') }}</option>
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
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Loading...') }}</span>
                        </div>
                    </div>
                </Transition>

                <table class="w-full table-fixed divide-y divide-gray-200 dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-900 text-nowrap">
                        <tr>
                            <template v-for="col in columns" :key="col.key">
                                <TableHeaderCellSort 
                                    v-if="col.sortable"
                                    :class="[col.class || '', compact ? 'px-3 py-2' : '']"
                                    :label="col.label" 
                                    :field="col.key" 
                                    :current-sort="localFilters[sortName]" 
                                    :current-direction="localFilters[directionName]" 
                                    :query-params="localFilters"
                                    :route-params="routeParams"
                                    :sort-name="sortName"
                                    :direction-name="directionName"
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
                                <template v-if="col.filterable">
                                    <label class="sr-only">{{ __('Filter by') }} {{ col.label }}</label>
                                    
                                    <!-- Select Filter -->
                                    <select
                                        v-if="col.filterType === 'select'"
                                        v-model="searchValues[col.key]"
                                        class="w-full text-xs rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 px-2 py-1 cursor-pointer"
                                    >
                                        <option value="">{{ __('All') }}</option>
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
                                            :title="__('Filter by') + ' ' + col.label"
                                            :placeholder="__('Filter by') + ' ' + col.label"
                                        >
                                        <button 
                                            v-if="searchValues[col.key]"
                                            @click="searchValues[col.key] = ''"
                                            class="absolute right-0 top-1/2 -translate-y-1/2 translate-x-1/2 flex items-center justify-center w-5 h-5 rounded-full bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-400 hover:text-gray-600 dark:hover:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 transition-all cursor-pointer z-10 shadow-sm"
                                            :title="__('Clear filter')"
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
                                {{ __('No records found.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div :class="compact ? 'mt-2' : ''">
                <Pagination :links="items.links" :compact="compact" @page-change="handlePageChange" />
            </div>
        </div>
    </div>

    <!-- Confirmation Modal -->
    <ConfirmationModal
        :show="confirmingDeletion"
        :title="__('Confirm Deletion')"
        :message="__(deleteMessage)"
        :confirm-text="__('Delete')"
        :cancel-text="__('Cancel')"
        @close="closeModal"
        @confirm="confirmDeletion"
    />
</template>
