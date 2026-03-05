<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/Table/DataTable.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';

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
    config: {
        type: Object,
        default: () => ({}),
    },
});
</script>

<template>
    <Head :title="$t('Materials for') + ' ' + provider.name" />

    <AuthenticatedLayout>
        <template #header>              
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ $t('Materials for') }}: {{ provider.name }}
            </h2>
        </template>

        <div class="p-6">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm rounded-lg border border-gray-200 dark:border-gray-700">
                <div class="p-6 text-gray-900 dark:text-gray-100">
                    <DataTable 
                            :items="materials" 
                            :columns="columns" 
                            :filters="filters"
                            :config="config" 
                            :route-params="{ provider: provider.id }"
                            route-name="providers.materials"
                        >
                            <template #actions-top>
                                <Link :href="route('providers.index')" class="text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 transition-colors">
                                    <ArrowLeft class="w-6 h-6" />
                                </Link>
                            </template>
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
    </AuthenticatedLayout>
</template>
