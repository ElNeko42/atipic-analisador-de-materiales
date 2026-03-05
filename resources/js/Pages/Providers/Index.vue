<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/Table/DataTable.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Pencil, Trash2, Eye } from 'lucide-vue-next';
import { ref } from 'vue';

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
    config: {
        type: Object,
        default: () => ({}),
    },
});

const tableRef = ref(null);
</script>

<template>
    <Head :title="$t('Providers')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ $t('Providers') }}
            </h2>
        </template>

        <div class="p-6">
            <DataTable 
                    ref="tableRef"
                    :items="providers" 
                    :columns="columns" 
                    :filters="filters"
                    :config="config" 
                    route-name="providers.index"
                    delete-route="providers.destroy"
                    :delete-message="$t('Are you sure you want to delete this provider?')"
                >
                    <template #actions-top>
                        <Link :href="route('providers.create')">
                            <PrimaryButton class="flex items-center gap-2">
                                <Plus class="w-4 h-4" />
                                {{ $t('Add Provider') }}
                            </PrimaryButton>
                        </Link>
                    </template>
                    <template #actions="{ item }">
                        <Link 
                            :href="route('providers.materials', item.id)" 
                            class="text-emerald-600 hover:text-emerald-900 dark:text-emerald-400 dark:hover:text-emerald-300 transition-colors cursor-pointer" 
                            :title="$t('View Materials')"
                        >
                            <Eye class="w-4 h-4" />
                        </Link>
                        <Link 
                            :href="route('providers.edit', item.id)" 
                            class="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-300 transition-colors cursor-pointer" 
                            :title="$t('Edit')"
                        >
                            <Pencil class="w-4 h-4" />
                        </Link>
                        <button 
                            @click="tableRef.deleteItem(item.id)" 
                            class="text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 transition-colors cursor-pointer" 
                            :title="$t('Delete')"
                        >
                            <Trash2 class="w-4 h-4" />
                        </button>
                    </template>
                </DataTable>
        </div>
    </AuthenticatedLayout>
</template>
