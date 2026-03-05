<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/Table/DataTable.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Pencil, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps({
    materials: {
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
    <Head :title="$t('Materials')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ $t('Materials') }}
            </h2>
        </template>

        <div class="p-6">
            <DataTable 
                    ref="tableRef"
                    :items="materials" 
                    :columns="columns" 
                    :filters="filters"
                    :config="config" 
                    route-name="materials.index"
                    delete-route="materials.destroy"
                    :delete-message="$t('Are you sure you want to delete this material?')""
                >
                    <template #actions-top>
                        <Link :href="route('materials.create')">
                            <PrimaryButton class="flex items-center gap-2">
                                <Plus class="w-4 h-4" />
                                {{ $t('Add Material') }}
                            </PrimaryButton>
                        </Link>
                    </template>
                    <template #actions="{ item }">
                        <Link 
                            :href="route('materials.edit', item.id)" 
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
