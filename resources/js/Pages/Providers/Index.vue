<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import CreateButton from '@/Components/Buttons/CreateButton.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import ViewIcon from '@/Components/Icons/ViewIcon.vue';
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
    <Head :title="$t('providers.title')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ $t('providers.title') }}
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
                        :href="route('providers.create')" 
                        :label="$t('providers.add')" 
                    />
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex justify-end gap-2">
                        <ViewIcon 
                            v-if="row.num_materials > 0"
                            :href="route('providers.materials', row.id)" 
                            :title="$t('providers.view_materials')"
                        />
                        <EditIcon 
                            :href="route('providers.edit', row.id)" 
                            :title="$t('providers.edit')"
                        />
                        <DeleteIcon 
                            @click="confirmDelete('providers.destroy', row.id, {
                                    title: $t('providers.delete_confirm_title'),
                                    message: $t('providers.delete_confirm_message')
                                })" 
                            :title="$t('providers.delete')"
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
