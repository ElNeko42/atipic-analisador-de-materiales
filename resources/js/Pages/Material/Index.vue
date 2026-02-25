<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/Table/DataTable.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Plus, Pencil, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps({
    materials: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const page = usePage();
const __ = (key) => page.props.translations[key] || key;
const tableRef = ref(null);

const columns = [
    { key: 'name', label: __('Name'), sortable: true, filterable: true, class: 'w-1/4' },
    { key: 'model', label: __('Model'), sortable: true, filterable: true, class: 'w-1/6' },
    { key: 'description', label: __('Description'), sortable: true, filterable: true, class: 'w-1/3' },
    { key: 'color', label: __('Color'), sortable: true, filterable: true, class: 'w-1/6' },
    { key: 'dimensions', label: __('Dimensions'), sortable: true, filterable: true, class: 'w-1/6' },
    { key: 'unit', label: __('Unit'), sortable: true, filterable: false, class: 'w-1/12' },
];
</script>

<template>
    <Head :title="__('Materials')" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                    {{ __('Materials') }}
                </h2>
                <Link :href="route('material.create')">
                    <PrimaryButton class="flex items-center gap-2">
                        <Plus class="w-4 h-4" />
                        {{ __('Add Material') }}
                    </PrimaryButton>
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <DataTable 
                    ref="tableRef"
                    :items="materials" 
                    :columns="columns" 
                    :filters="filters" 
                    route-name="material.index"
                    :delete-message="__('Are you sure you want to delete this material?')"
                >
                    <template #actions="{ item }">
                        <Link 
                            :href="route('material.edit', item.id)" 
                            class="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-300 transition-colors cursor-pointer" 
                            :title="__('Edit')"
                        >
                            <Pencil class="w-4 h-4" />
                        </Link>
                        <button 
                            @click="tableRef.deleteItem(item.id)" 
                            class="text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 transition-colors cursor-pointer" 
                            :title="__('Delete')"
                        >
                            <Trash2 class="w-4 h-4" />
                        </button>
                    </template>
                </DataTable>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
