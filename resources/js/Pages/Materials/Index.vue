<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Pencil, Trash2 } from 'lucide-vue-next';
import { useTableActions } from '@/Composables/useTableActions';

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

const { deleteState, confirmDelete, executeDelete, closeDeleteModal } = useTableActions();
</script>

<template>
    <Head :title="$t('materials.title')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ $t('materials.title') }}
            </h2>
        </template>

        <div class="p-6">
            <DataTable 
                    :data="materials" 
                    :columns="columns" 
                    :filters="filters"
                    :config="config"
                    :only="['materials', 'filters', 'config']"
                >
                <template #header-left>
                    <Link :href="route('materials.create')">
                        <PrimaryButton class="flex items-center gap-2">
                            <Plus class="w-4 h-4" />
                            {{ $t('materials.add') }}
                        </PrimaryButton>
                    </Link>
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex justify-end gap-2">
                        <Link 
                            :href="route('materials.edit', row.id)" 
                            class="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-300 transition-colors cursor-pointer" 
                            :title="$t('materials.edit')"
                        >
                            <Pencil class="w-4 h-4" />
                        </Link>
                        <button 
                            @click="confirmDelete('materials.destroy', row.id, {
                                    title: $t('materials.delete_confirm_title'),
                                    message: $t('materials.delete_confirm_message')
                                })" 
                            class="text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 transition-colors cursor-pointer" 
                            :title="$t('materials.delete')"
                        >
                            <Trash2 class="w-4 h-4" />
                        </button>
                    </div>
                </template>
            </DataTable>
        </div>
        <ConfirmationModal
            :show="deleteState.show"
            :title="deleteState.title"
            :message="deleteState.message"
            @close="closeDeleteModal"
            @confirm="executeDelete"
        />
    </AuthenticatedLayout>
</template>
