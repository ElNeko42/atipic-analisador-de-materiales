<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/DataTable.vue';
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
    data: {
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
    <Head :title="$t('providers.materials.for') + ' ' + provider.name" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ $t('providers.materials.for') }}: {{ provider.name }}
            </h2>
        </template>

        <div class="p-6">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm rounded-lg border border-gray-200 dark:border-gray-700">
                <div class="p-6 text-gray-900 dark:text-gray-100">
                    <DataTable
                            :columns="columns"
                            :data="data"
                            :filters="filters"
                            :config="config"
                        >
                        <template #header-left>
                            <Link :href="route('providers.index')" class="inline-flex items-center text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 transition-colors w-fit">
                                <ArrowLeft class="w-6 h-6 me-2" />
                                {{ $t('Back') }}
                            </Link>
                        </template>

                        <template #cell-provQuantity="{ row }">
                            {{ row.provQuantity }} {{ row.unit }}
                        </template>

                        <template #cell-provDiscount="{ row }">
                            {{ row.provDiscount ? row.provDiscount + ' %' : '' }}
                        </template>

                        <template #cell-provPrice="{ row }">
                            {{ row.provPrice }} €
                        </template>

                        <template #cell-provUnitPrice="{ row }">
                            {{ row.provUnitPrice }} €
                        </template>

                        <template #cell-provTotalPrice="{ row }">
                            {{ row.provTotalPrice }} €
                        </template>
                    </DataTable>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
