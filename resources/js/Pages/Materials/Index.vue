<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import CreateButton from '@/Components/Buttons/CreateButton.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import EditIcon from '@/Components/Icons/EditIcon.vue';
import DeleteIcon from '@/Components/Icons/DeleteIcon.vue';
import { Head } from '@inertiajs/vue3';
import { useTableActions } from '@/Composables/useTableActions';

const props = defineProps({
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
                    :columns="columns" 
                    :data="data" 
                    :filters="filters"
                    :config="config"
                >
                <template #header-left>
                    <CreateButton 
                        :href="route('materials.create')" 
                        :label="$t('materials.add')" 
                    />
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex justify-end gap-2">
                        <EditIcon 
                            :href="route('materials.edit', row.id)" 
                            :title="$t('materials.edit')"
                        />
                        <DeleteIcon 
                            @click="confirmDelete('materials.destroy', row.id, {
                                    title: $t('materials.delete_confirm_title'),
                                    message: $t('materials.delete_confirm_message')
                                })" 
                            :title="$t('materials.delete')"
                        />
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
