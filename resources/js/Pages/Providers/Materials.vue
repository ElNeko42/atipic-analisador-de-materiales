<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/Buttons/SecondaryButton.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { ArrowLeft, Pencil, Trash2, Save, Loader2 } from 'lucide-vue-next';

const props = defineProps({
    provider: { type: Object, required: true },
    columns:  { type: Array, required: true },
    data:     { type: Object, required: true },
    filters:  { type: Object, default: () => ({}) },
    config:   { type: Object, default: () => ({}) },
});

const editingRow    = ref(null);
const showEditModal = ref(false);
const isSaving      = ref(false);

const editForm = ref({
    reference:   '',
    description: '',
    quantity:    0,
    price:       0,
    discount:    0,
});

const computedTotal = computed(() => {
    const p = parseFloat(editForm.value.price)    || 0;
    const q = parseFloat(editForm.value.quantity) || 0;
    const d = parseFloat(editForm.value.discount) || 0;
    return (p * q * (1 - d / 100)).toFixed(2);
});

const openEdit = (row) => {
    editingRow.value = row;
    editForm.value = {
        reference:   row.provReference   ?? '',
        description: row.provDescription ?? '',
        quantity:    row.provQuantity     ?? 0,
        price:       row.provPrice        ?? 0,
        discount:    row.provDiscount     ?? 0,
    };
    showEditModal.value = true;
};

const saveEdit = () => {
    if (isSaving.value) return;
    isSaving.value = true;
    router.patch(
        route('providers.materials.update', { provider: props.provider.id, providerMaterial: editingRow.value.id }),
        editForm.value,
        {
            preserveScroll: true,
            onSuccess: () => { showEditModal.value = false; editingRow.value = null; },
            onFinish: () => { isSaving.value = false; },
        }
    );
};

const deletingId      = ref(null);
const showDeleteModal = ref(false);
const isDeleting      = ref(false);

const openDelete = (row) => {
    deletingId.value  = row.id;
    showDeleteModal.value = true;
};

const confirmDelete = () => {
    if (isDeleting.value) return;
    isDeleting.value = true;
    router.delete(
        route('providers.materials.destroy', { provider: props.provider.id, providerMaterial: deletingId.value }),
        {
            preserveScroll: true,
            onSuccess: () => { showDeleteModal.value = false; deletingId.value = null; },
            onFinish: () => { isDeleting.value = false; },
        }
    );
};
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
                    <DataTable :columns="columns" :data="data" :filters="filters" :config="config">
                        <template #header-left>
                            <Link :href="route('providers.index')" class="inline-flex items-center text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 transition-colors w-fit">
                                <ArrowLeft class="w-6 h-6 me-2" />
                                {{ $t('Back') }}
                            </Link>
                        </template>

                        <template #cell-provDescription="{ row }">
                            <span class="block truncate max-w-xs" :title="row.provDescription">{{ row.provDescription }}</span>
                        </template>

                        <template #cell-fileName="{ row }">
                            <a v-if="row.filePath" :href="route('providers.files.serve', { provider: provider.id, providerFile: row.providerFileId })" target="_blank" class="text-blue-600 hover:underline dark:text-blue-400">
                                {{ row.fileName }}
                            </a>
                            <span v-else>{{ row.fileName }}</span>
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

                        <template #cell-actions="{ row }">
                            <div class="flex items-center gap-1.5 justify-end">
                                <button @click="openEdit(row)"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-950/30 transition-colors cursor-pointer"
                                    :title="$t('Edit')">
                                    <Pencil class="w-4 h-4" />
                                </button>
                                <button @click="openDelete(row)"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-red-500 dark:hover:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/30 transition-colors cursor-pointer"
                                    :title="$t('Delete')">
                                    <Trash2 class="w-4 h-4" />
                                </button>
                            </div>
                        </template>
                    </DataTable>
                </div>
            </div>
        </div>

        <!-- Edit modal -->
        <Modal :show="showEditModal" max-width="lg" @close="showEditModal = false">
            <div class="p-6">
                <h3 class="text-lg font-semibold text-slate-800 dark:text-slate-100 mb-5">
                    {{ $t('Edit') }} · <span class="font-normal text-slate-500">{{ editingRow?.name }}</span>
                </h3>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">{{ $t('Reference') }}</label>
                        <input v-model="editForm.reference" type="text"
                            class="w-full h-9 px-3 text-sm rounded-lg border border-slate-300 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-400 outline-none transition-all" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">{{ $t('providers.materials.quantity') }}</label>
                        <input v-model="editForm.quantity" type="number" min="0" step="0.01"
                            class="w-full h-9 px-3 text-sm rounded-lg border border-slate-300 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-400 outline-none transition-all" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">{{ $t('Description') }}</label>
                        <textarea v-model="editForm.description" rows="2"
                            class="w-full px-3 py-2 text-sm rounded-lg border border-slate-300 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-400 outline-none transition-all resize-none" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">{{ $t('providers.materials.price') }} (€)</label>
                        <input v-model="editForm.price" type="number" min="0" step="0.01"
                            class="w-full h-9 px-3 text-sm rounded-lg border border-slate-300 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-400 outline-none transition-all" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">{{ $t('providers.materials.discount') }} (%)</label>
                        <input v-model="editForm.discount" type="number" min="0" max="100" step="0.01"
                            class="w-full h-9 px-3 text-sm rounded-lg border border-slate-300 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-400 outline-none transition-all" />
                    </div>
                </div>

                <div class="mt-4 px-3 py-2 rounded-lg bg-slate-50 dark:bg-white/5 text-sm text-slate-600 dark:text-slate-300 flex items-center justify-between">
                    <span class="text-xs font-medium text-slate-400 uppercase tracking-wider">{{ $t('providers.materials.total_price') }}</span>
                    <span class="font-bold text-slate-800 dark:text-slate-100">{{ computedTotal }} €</span>
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <SecondaryButton @click="showEditModal = false">{{ $t('Cancel') }}</SecondaryButton>
                    <button @click="saveEdit" :disabled="isSaving"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 disabled:opacity-50 transition-colors cursor-pointer">
                        <Loader2 v-if="isSaving" class="w-4 h-4 animate-spin" />
                        <Save v-else class="w-4 h-4" />
                        {{ $t('Save') }}
                    </button>
                </div>
            </div>
        </Modal>

        <!-- Delete confirmation -->
        <ConfirmationModal
            :show="showDeleteModal"
            :title="$t('Delete')"
            :message="$t('Are you sure you want to delete this material?')"
            :confirm-text="$t('Delete')"
            :cancel-text="$t('Cancel')"
            @close="showDeleteModal = false"
            @confirm="confirmDelete"
        />
    </AuthenticatedLayout>
</template>
