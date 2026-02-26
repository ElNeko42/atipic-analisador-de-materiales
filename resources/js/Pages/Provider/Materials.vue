<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/Table/DataTable.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import { useTranslation } from '@/Composables/useTranslation';

const props = defineProps({
    provider: {
        type: Object,
        required: true,
    },
    columns: {
        type: Array,
        required: true,
    },
    materials: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const { __ } = useTranslation();
</script>

<template>
    <Head :title="__('Materials for') + ' ' + provider.name" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center gap-4">
                <Link :href="route('provider.index')" class="text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 transition-colors">
                    <ArrowLeft class="w-6 h-6" />
                </Link>
                <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                    {{ __('Materials for') }}: {{ provider.name }}
                </h2>
            </div>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 text-gray-900 dark:text-gray-100">
                        <DataTable 
                            :items="materials" 
                            :columns="columns" 
                            :filters="filters" 
                            :route-params="{ provider: provider.id }"
                            route-name="provider.materials"
                        >
                            <template #cell-provQuantity="{ item }">
                                {{ item.provQuantity ? item.provQuantity + ' ' + item.unit : '-' }}
                            </template>
                            <template #cell-provDiscount="{ item }">
                                {{ item.provDiscount ? item.provDiscount + ' %' : '' }}
                            </template>
                            <template #cell-provPrice="{ item }">
                                {{ item.provPrice ? item.provPrice + ' €' : '' }}
                            </template>
                        </DataTable>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
