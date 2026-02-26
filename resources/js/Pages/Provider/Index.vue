<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/Table/DataTable.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Pencil, Trash2, Eye } from 'lucide-vue-next';
import { ref } from 'vue';
import { useTranslation } from '@/Composables/useTranslation';

const props = defineProps({
    providers: {
        type: Object,
        required: true,
    },
    columns: {
        type: Array,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const { __ } = useTranslation();
const tableRef = ref(null);
</script>

<template>
    <Head :title="__('Providers')" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                    {{ __('Providers') }}
                </h2>
                <Link :href="route('provider.create')">
                    <PrimaryButton class="flex items-center gap-2">
                        <Plus class="w-4 h-4" />
                        {{ __('Add Provider') }}
                    </PrimaryButton>
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <DataTable 
                    ref="tableRef"
                    :items="providers" 
                    :columns="columns" 
                    :filters="filters" 
                    route-name="provider.index"
                    delete-route="provider.destroy"
                    :delete-message="__('Are you sure you want to delete this provider?')"
                >
                    <template #actions="{ item }">
                        <Link 
                            :href="route('provider.materials', item.id)" 
                            class="text-emerald-600 hover:text-emerald-900 dark:text-emerald-400 dark:hover:text-emerald-300 transition-colors cursor-pointer" 
                            :title="__('View Materials')"
                        >
                            <Eye class="w-4 h-4" />
                        </Link>
                        <Link 
                            :href="route('provider.edit', item.id)" 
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
