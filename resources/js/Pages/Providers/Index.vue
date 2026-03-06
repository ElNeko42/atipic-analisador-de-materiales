<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Pencil, Trash2, Eye } from 'lucide-vue-next';
import { useTableActions } from '@/Composables/useTableActions';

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
                    :data="providers" 
                    :columns="columns" 
                    :filters="filters"
                    :config="config"
                    :only="['providers', 'filters', 'config']"
                >
                <template #header-left>
                    <Link :href="route('providers.create')">
                        <PrimaryButton class="flex items-center gap-2">
                            <Plus class="w-4 h-4" />
                            {{ $t('providers.add') }}
                        </PrimaryButton>
                    </Link>
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex justify-end gap-2">
                        <Link 
                            :href="route('providers.materials', row.id)" 
                            class="text-emerald-600 hover:text-emerald-900 dark:text-emerald-400 dark:hover:text-emerald-300 transition-colors cursor-pointer" 
                            :title="$t('providers.view_materials')"
                        >
                            <Eye class="w-4 h-4" />
                        </Link>
                        <Link 
                            :href="route('providers.edit', row.id)" 
                            class="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-300 transition-colors cursor-pointer" 
                            :title="$t('providers.edit')"
                        >
                            <Pencil class="w-4 h-4" />
                        </Link>
                        <button 
                            @click="confirmDelete('providers.destroy', row.id, {
                                    title: $t('providers.delete_confirm_title'),
                                    message: $t('providers.delete_confirm_message')
                                })" 
                            class="text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 transition-colors cursor-pointer" 
                            :title="$t('providers.delete')"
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
