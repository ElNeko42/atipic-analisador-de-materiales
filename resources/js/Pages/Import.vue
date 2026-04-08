<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import axios from 'axios';
import { trans } from 'laravel-vue-i18n';
import ImportSidebar from '@/Components/Import/ImportSidebar.vue';
import ImportProgress from '@/Components/Import/ImportProgress.vue';
import ImportResults from '@/Components/Import/ImportResults.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import {
    CloudUpload, FileText, Loader2, X, ArrowRight, CheckCircle, Save, Search, ArrowUp, RefreshCw, AlertTriangle,
} from 'lucide-vue-next';

const props = defineProps({
    sessions: Array,
    currentSessionId: String,
    initialProgress: Object,
    initialResults: Array,
    agent: { type: Object, required: true },
});

const sessionId      = ref(props.currentSessionId || null);
const selectedFiles  = ref([]);
const fileInput      = ref(null);
const isDragging     = ref(false);
const isProcessing   = ref(false);

const progressFiles  = ref(props.initialProgress?.import_files || []);
const progressStatus = ref(props.initialProgress?.status || null);
const pollTimer      = ref(null);
const importResults  = ref(props.initialResults || []);

const sessionToDelete  = ref(null);
const showDeleteModal  = ref(false);
const isSavingImport   = ref(false);
const saveSummary      = ref(null);
const serverError      = ref(null);
const searchFilter     = ref('');
const importResultsRef = ref(null);
const lastFiles        = ref(null);
const isRetrying       = ref(false);

const toast     = ref(null);
let toastTimer  = null;

const showToast = (type, message) => {
    if (toastTimer) clearTimeout(toastTimer);
    toast.value = { type, message };
    toastTimer = setTimeout(() => { toast.value = null; }, 4000);
};

const failedFiles = computed(() => {
    if (!lastFiles.value) return [];
    const failedNames = new Set(
        progressFiles.value.filter(f => f.status === 'error').map(f => f.file_name)
    );
    return lastFiles.value.filter(f => failedNames.has(f.name));
});

const currentView = computed(() => {
    if (saveSummary.value) return 'saved';
    if (progressStatus.value === 'processing') return 'processing';
    if (importResults.value.length > 0) return 'results';
    if (['completed', 'completed_with_errors', 'error'].includes(progressStatus.value)) return 'results';
    return 'upload';
});

onMounted(() => {
    if (!sessionId.value) {
        sessionId.value = generateSessionId();
    }
    if (props.initialProgress?.status === 'processing') {
        startPolling();
    }
});

onBeforeUnmount(() => {
    stopPolling();
    if (toastTimer) clearTimeout(toastTimer);
});

const generateSessionId = () => crypto.randomUUID();

const ALLOWED_MIMES = [
    'application/pdf',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'text/csv',
];
const MAX_FILE_SIZE = 10 * 1024 * 1024;

const triggerFileInput = () => fileInput.value?.click();

const addFiles = (fileList) => {
    for (const file of fileList) {
        if (!ALLOWED_MIMES.includes(file.type)) {
            alert(trans('Only PDF, Excel or CSV files are accepted.') + ` (${file.name})`);
            continue;
        }
        if (file.size > MAX_FILE_SIZE) {
            alert(trans('The file exceeds the maximum size of 10 MB.') + ` (${file.name})`);
            continue;
        }
        if (selectedFiles.value.some(f => f.name === file.name && f.size === file.size)) {
            continue;
        }
        selectedFiles.value.push(file);
    }
};

const handleFileChange = (e) => {
    addFiles(e.target.files);
    if (fileInput.value) fileInput.value.value = '';
};

const removeFile = (index) => {
    selectedFiles.value.splice(index, 1);
};

const removeAllFiles = () => {
    selectedFiles.value = [];
    if (fileInput.value) fileInput.value.value = '';
};

const onDragEnter = (e) => { e.preventDefault(); isDragging.value = true; };
const onDragOver  = (e) => { e.preventDefault(); isDragging.value = true; };
const onDragLeave = (e) => {
    if (e.currentTarget.contains(e.relatedTarget)) return;
    isDragging.value = false;
};
const onDrop = (e) => {
    e.preventDefault();
    isDragging.value = false;
    if (e.dataTransfer?.files?.length) {
        addFiles(e.dataTransfer.files);
    }
};

const canProcess = computed(() => !isProcessing.value && selectedFiles.value.length > 0);

const fileExtension = (name) => name.split('.').pop()?.toLowerCase() || '';

const fileSizeLabel = (size) => {
    if (size < 1024) return `${size} B`;
    if (size < 1024 * 1024) return `${(size / 1024).toFixed(0)} KB`;
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
};

const buildFormData = (files) => {
    const formData = new FormData();
    formData.append('session_id', sessionId.value);
    files.forEach((file, idx) => {
        formData.append(`files[${idx}]`, file, file.name);
    });
    return formData;
};

const processFiles = async () => {
    if (!canProcess.value) return;

    const files = [...selectedFiles.value];
    isProcessing.value = true;
    serverError.value = null;

    progressFiles.value = files.map((f, idx) => ({
        index: idx + 1,
        file_name: f.name,
        status: 'pending',
    }));
    progressStatus.value = 'processing';

    lastFiles.value = files;
    removeAllFiles();

    try {
        await axios.post(route('import.process'), buildFormData(files), {
            headers: { 'Content-Type': 'multipart/form-data' },
            timeout: 120_000,
        });

        startPolling();

        if (!props.currentSessionId) {
            router.visit(route('import.show', sessionId.value), {
                preserveState: true,
                preserveScroll: true,
                only: ['sessions'],
            });
        }
    } catch (error) {
        progressStatus.value = 'error';
        progressFiles.value = progressFiles.value.map(f => ({
            ...f,
            status: 'error',
            error: error.response?.data?.error ?? trans('Server error.'),
        }));
        isProcessing.value = false;
    }
};

const retryFailedFiles = async () => {
    if (!failedFiles.value.length || isRetrying.value) return;
    isRetrying.value = true;
    serverError.value = null;

    const filesToRetry = failedFiles.value;

    progressFiles.value = progressFiles.value.map(f =>
        f.status === 'error' ? { ...f, status: 'pending' } : f
    );
    progressStatus.value = 'processing';

    try {
        await axios.post(route('import.process'), buildFormData(filesToRetry), {
            headers: { 'Content-Type': 'multipart/form-data' },
            timeout: 120_000,
        });
        startPolling();
    } catch (error) {
        progressStatus.value = progressFiles.value.some(f => f.status === 'completed')
            ? 'completed_with_errors'
            : 'error';
        progressFiles.value = progressFiles.value.map(f =>
            f.status === 'pending' ? { ...f, status: 'error', error: error.response?.data?.error ?? trans('Server error.') } : f
        );
    } finally {
        isRetrying.value = false;
    }
};

const startPolling = () => {
    stopPolling();
    pollTimer.value = setInterval(async () => {
        try {
            const { data } = await axios.get(route('import.progress', sessionId.value));

            progressFiles.value  = data.import_files || [];
            progressStatus.value = data.status || 'processing';

            if (['completed', 'completed_with_errors', 'error', 'cancelled'].includes(data.status)) {
                stopPolling();
                isProcessing.value = false;

                const newResults = data.results || [];
                if (importResults.value.length > 0 && newResults.length > 0) {
                    const existingIndexes = new Set(importResults.value.map(r => r._file_index));
                    const merged = [...importResults.value];
                    for (const r of newResults) {
                        if (existingIndexes.has(r._file_index)) {
                            const i = merged.findIndex(x => x._file_index === r._file_index);
                            merged[i] = r;
                        } else {
                            merged.push(r);
                        }
                    }
                    merged.sort((a, b) => (a._file_index ?? 0) - (b._file_index ?? 0));
                    importResults.value = merged;
                } else {
                    importResults.value = newResults;
                }

                router.reload({
                    only: ['sessions'],
                    preserveState: true,
                    preserveScroll: true,
                });
            }
        } catch {
        }
    }, 2500);
};

const stopPolling = () => {
    if (pollTimer.value) {
        clearInterval(pollTimer.value);
        pollTimer.value = null;
    }
};

const mapResultsPayload = (editedResults) =>
    editedResults.map(r => ({
        proveedor_extraido: {
            nombre:    r.extracted_provider?.name     || '',
            nif:       r.extracted_provider?.nif      || null,
            email:     r.extracted_provider?.email    || null,
            telefono:  r.extracted_provider?.phone    || null,
            direccion: r.extracted_provider?.address  || null,
            web:       r.extracted_provider?.website  || null,
            contacto:  r.extracted_provider?.contact  || null,
        },
        metadata: r.metadata || {},
        productos: (r.materials || []).map(m => ({
            action:                m.action,
            selected_match:        m.selected_match        || null,
            nombre_propuesto:      m.proposed_name         || null,
            nombre:                m.name                  || null,
            modelo:                m.model                 || null,
            descripcion_proveedor: m.provider_description  || null,
            descripcion_material:  m.material_description  || null,
            referencia:            m.reference             || null,
            color:                 m.color                 || null,
            dimensiones:           m.dimensions            || null,
            keyword:               m.keyword               || null,
            keywords:              m.keywords              || [],
            unidad:                m.unit                  || null,
            cantidad:              m.quantity              ?? null,
            precio:                m.price                 ?? null,
            descuento:             m.discount              ?? null,
        })),
    }));

const saveResults = async (editedResults) => {
    if (isSavingImport.value) return;
    isSavingImport.value = true;
    serverError.value = null;

    try {
        const { data } = await axios.post(route('import.save', sessionId.value), {
            results: mapResultsPayload(editedResults),
        });

        saveSummary.value = data.summary;
        importResults.value = [];
        progressStatus.value = 'saved';
        router.reload({
            only: ['sessions'],
            preserveState: true,
            preserveScroll: true,
        });
    } catch (error) {
        console.error("Error details:", error.response?.data);

        if (error.response?.status === 422 && error.response?.data?.errors) {
            importResultsRef.value?.applyServerErrors(error.response.data.errors);
            serverError.value = trans('Some required fields are missing. Please review the fields marked in red.');
        } else if (error.response?.data?.details) {
            serverError.value = error.response.data.details;
        } else if (error.response?.data?.error) {
            serverError.value = error.response.data.error;
        } else {
            serverError.value = trans('Error saving import. Please try again.');
        }
    } finally {
        isSavingImport.value = false;
    }
};

const createNewImport = () => router.visit(route('import'));
const confirmDeletion = (session) => { sessionToDelete.value = session; showDeleteModal.value = true; };
const deleteSession = async () => {
    if (!sessionToDelete.value) return;

    const targetId = sessionToDelete.value.session_id;

    showDeleteModal.value = false;
    sessionToDelete.value = null;

    try {
        await axios.delete(route('import.destroy', targetId));
        showToast('success', trans('Import deleted successfully.'));
        if (sessionId.value === targetId) {
            router.visit(route('import'));
        } else {
            router.reload({ only: ['sessions'], preserveState: true, preserveScroll: true });
        }
    } catch {
        showToast('error', trans('Error deleting the import. Please try again.'));
    }
};
</script>

<template>
    <Head :title="$t('Import Data')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ $t('Import Data') }}
            </h2>
        </template>

        <div class="flex flex-col md:flex-row h-[calc(100dvh-65px)] overflow-hidden">

            <ImportSidebar
                :sessions="sessions"
                :current-session-id="sessionId"
                @new-import="createNewImport"
                @delete="confirmDeletion"
            />

            <div class="flex-1 flex flex-col overflow-hidden">

                <div class="flex items-center gap-4 px-4 md:px-8 py-4 border-b border-slate-200 dark:border-white/5 bg-white/30 dark:bg-transparent backdrop-blur-md shrink-0">
                    <div class="relative shrink-0">
                        <img :alt="agent.description" :src="agent.avatar"
                            class="h-12 w-12 rounded-xl object-cover ring-2 ring-white/10">
                        <div class="absolute -bottom-1 -right-1 h-3.5 w-3.5 rounded-full bg-emerald-500 border-2 border-white dark:border-[#0f172a]"></div>
                    </div>
                    <div class="shrink-0">
                        <h3 class="text-lg font-bold leading-none text-slate-800 dark:text-slate-100">
                            {{ agent.name }}
                        </h3>
                        <p class="text-xs text-slate-500 font-medium mt-1">{{ agent.description }}</p>
                    </div>

                    <template v-if="currentView === 'results'">
                        <div class="flex-1 max-w-md mx-auto">
                            <div class="relative">
                                <Search class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400 pointer-events-none" />
                                <input
                                    v-model="searchFilter"
                                    type="text"
                                    :placeholder="$t('Filter by material name...')"
                                    class="w-full h-9 pl-9 pr-8 text-sm rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-400/60 outline-none transition-all"
                                />
                                <button
                                    v-if="searchFilter"
                                    @click="searchFilter = ''"
                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 p-0.5 rounded text-slate-400 hover:text-slate-600 transition-colors cursor-pointer"
                                >
                                    <X class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>
                        <button
                            v-if="importResultsRef?.showScrollTop"
                            @click="importResultsRef?.scrollToTop()"
                            class="shrink-0 flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 dark:border-white/10 text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-white/10 transition-all cursor-pointer"
                            :title="$t('Scroll to top')"
                        >
                            <ArrowUp class="w-4 h-4" />
                        </button>
                        <button
                            @click="importResultsRef?.triggerSave()"
                            :disabled="isSavingImport"
                            class="shrink-0 flex items-center gap-2 px-5 h-10 rounded-xl bg-indigo-600 text-white text-sm font-semibold shadow-sm hover:bg-indigo-700 transition-all active:scale-[0.98] disabled:opacity-50 cursor-pointer"
                        >
                            <Loader2 v-if="isSavingImport" class="w-4 h-4 animate-spin" />
                            <Save v-else class="w-4 h-4" />
                            {{ $t('Save Import') }}
                        </button>
                    </template>
                </div>

                <div v-if="currentView === 'upload'" class="flex-1 flex flex-col overflow-y-auto">
                    <div class="flex-1 flex items-center justify-center px-4 py-8">
                        <div class="w-full max-w-xl">

                            <div class="text-center mb-8">
                                <div class="mx-auto mb-5 flex h-20 w-20 items-center justify-center rounded-full bg-indigo-50 dark:bg-indigo-950/40">
                                    <CloudUpload class="h-10 w-10 text-indigo-500 dark:text-indigo-400" />
                                </div>
                                <h2 class="text-2xl font-bold text-slate-800 dark:text-slate-100">
                                    {{ $t('Upload Supplier Documents') }}
                                </h2>
                                <p class="mt-2 text-sm text-slate-500 dark:text-slate-400 leading-relaxed max-w-md mx-auto">
                                    {{ $t('Drag multiple files. ValerIAn will group them by supplier automatically.') }}
                                </p>
                            </div>

                            <div
                                class="relative rounded-2xl border-2 border-dashed transition-all duration-200 cursor-pointer"
                                :class="isDragging
                                    ? 'border-indigo-400 bg-indigo-50/60 dark:bg-indigo-950/30 scale-[1.01]'
                                    : 'border-slate-300 dark:border-white/15 bg-white/50 dark:bg-white/[0.02] hover:border-indigo-300 dark:hover:border-indigo-600/40 hover:bg-indigo-50/30 dark:hover:bg-indigo-950/20'"
                                @click="triggerFileInput"
                                @dragenter="onDragEnter"
                                @dragover="onDragOver"
                                @dragleave="onDragLeave"
                                @drop="onDrop"
                            >
                                <input
                                    type="file"
                                    ref="fileInput"
                                    class="hidden"
                                    accept=".xlsx,.xls,.pdf,.csv"
                                    multiple
                                    @change="handleFileChange"
                                >

                                <div v-if="selectedFiles.length === 0"
                                    class="flex flex-col items-center justify-center py-12 px-6">
                                    <FileText class="h-12 w-12 text-slate-300 dark:text-slate-600 mb-4" />
                                    <p class="text-sm font-medium text-slate-600 dark:text-slate-300 text-center">
                                        {{ $t('Select or drag PDFs here') }}
                                    </p>
                                    <p class="text-xs text-indigo-400 dark:text-indigo-500 mt-1.5 text-center">
                                        {{ $t('Supports multiple PDFs and Excel spreadsheets') }}
                                    </p>
                                </div>

                                <div v-else class="p-4 flex flex-col" @click.stop>
                                    <div class="flex items-center justify-between px-1 pb-2 border-b border-slate-100 dark:border-white/5 mb-2">
                                        <span class="text-xs font-semibold text-slate-600 dark:text-slate-300">
                                            {{ selectedFiles.length }} {{ selectedFiles.length === 1 ? $t('file ready') : $t('files ready') }}
                                        </span>
                                        <button
                                            type="button"
                                            @click.stop="removeAllFiles"
                                            class="text-xs text-slate-400 hover:text-red-500 transition-colors cursor-pointer"
                                        >
                                            {{ $t('Remove all') }}
                                        </button>
                                    </div>

                                    <div class="space-y-2 max-h-[280px] overflow-y-auto overscroll-contain pr-1">
                                        <div
                                            v-for="(file, idx) in selectedFiles"
                                            :key="file.name + idx"
                                            class="flex items-center gap-3 px-4 py-3 rounded-xl bg-white dark:bg-white/5 border border-slate-200 dark:border-white/10 group transition-all hover:shadow-sm"
                                        >
                                            <div class="shrink-0 flex h-10 w-10 items-center justify-center rounded-lg text-xs font-bold uppercase"
                                                :class="{
                                                    'bg-red-50 dark:bg-red-950/30 text-red-500': fileExtension(file.name) === 'pdf',
                                                    'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-600': ['xlsx','xls','csv'].includes(fileExtension(file.name)),
                                                }">
                                                {{ fileExtension(file.name) }}
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-medium text-slate-700 dark:text-slate-200 truncate">
                                                    {{ file.name }}
                                                </p>
                                                <p class="text-xs text-slate-400 dark:text-slate-500">
                                                    {{ fileSizeLabel(file.size) }}
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                @click.stop="removeFile(idx)"
                                                class="shrink-0 p-1.5 rounded-lg text-slate-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 transition-colors opacity-0 group-hover:opacity-100 cursor-pointer"
                                                :title="$t('Remove file')"
                                            >
                                                <X class="w-4 h-4" />
                                            </button>
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        @click.stop="triggerFileInput"
                                        class="mt-2 shrink-0 w-full flex items-center justify-center gap-2 py-2.5 rounded-xl border border-dashed border-slate-300 dark:border-white/15 text-xs text-slate-400 dark:text-slate-500 hover:text-indigo-500 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-600/40 transition-colors cursor-pointer"
                                    >
                                        <CloudUpload class="w-3.5 h-3.5" />
                                        {{ $t('Add more files') }}
                                    </button>
                                </div>
                            </div>

                            <button
                                type="button"
                                @click="processFiles"
                                :disabled="!canProcess"
                                class="mt-6 w-full flex items-center justify-center gap-2 h-14 rounded-2xl text-sm font-semibold transition-all duration-200 disabled:opacity-40 disabled:cursor-not-allowed"
                                :class="canProcess
                                    ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25 hover:bg-indigo-700 hover:shadow-indigo-500/40 hover:scale-[1.01] active:scale-[0.99]'
                                    : 'bg-slate-200 dark:bg-white/10 text-slate-400 dark:text-slate-500'"
                            >
                                <Loader2 v-if="isProcessing" class="animate-spin w-5 h-5" />
                                <template v-else>
                                    {{ $t('Process') }}
                                    <span v-if="selectedFiles.length > 0" class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-white/20 text-xs font-bold">
                                        {{ selectedFiles.length }}
                                    </span>
                                    {{ selectedFiles.length === 1 ? $t('file') : $t('files') }}
                                    <ArrowRight class="w-4 h-4" />
                                </template>
                            </button>

                            <p class="mt-3 text-center text-xs text-slate-400 dark:text-slate-500">
                                PDF · Excel (.xlsx / .xls) · CSV — {{ $t('max') }} 10 MB
                            </p>
                        </div>
                    </div>
                </div>

                <div v-else-if="currentView === 'processing'" class="flex-1 flex flex-col overflow-y-auto">
                    <div class="flex-1 flex items-center justify-center px-4 py-8">
                        <div class="flex flex-col items-center gap-4 w-full max-w-xl">
                            <ImportProgress
                                :files="progressFiles"
                                :status="progressStatus"
                            />
                        </div>
                    </div>
                </div>

                <div v-else-if="currentView === 'results'" class="flex-1 overflow-y-auto px-4 md:px-8 py-6">
                    <div v-if="failedFiles.length"
                        class="mb-6 flex flex-col sm:flex-row sm:items-center gap-3 px-4 py-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/20 border border-amber-200 dark:border-amber-800/30"
                    >
                        <AlertTriangle class="w-5 h-5 text-amber-500 shrink-0" />
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-semibold text-amber-800 dark:text-amber-300">
                                {{ failedFiles.length }} {{ failedFiles.length === 1 ? $t('file failed to process') : $t('files failed to process') }}
                            </p>
                            <p class="text-xs text-amber-600 dark:text-amber-400 mt-0.5 truncate">
                                {{ failedFiles.map(f => f.name).join(', ') }}
                            </p>
                        </div>
                        <button
                            @click="retryFailedFiles"
                            :disabled="isRetrying"
                            class="shrink-0 flex items-center gap-2 px-4 py-2 rounded-xl bg-amber-500 text-white text-sm font-semibold hover:bg-amber-600 transition-all active:scale-[0.98] disabled:opacity-50 cursor-pointer"
                        >
                            <Loader2 v-if="isRetrying" class="w-4 h-4 animate-spin" />
                            <RefreshCw v-else class="w-4 h-4" />
                            {{ $t('Retry failed') }}
                        </button>
                    </div>
                    <ImportResults
                        ref="importResultsRef"
                        :results="importResults"
                        :session-id="sessionId"
                        :is-saving="isSavingImport"
                        :server-error="serverError"
                        :search-filter="searchFilter"
                        @save="saveResults"
                        @clear-error="serverError = null"
                    />
                </div>

                <div v-else-if="currentView === 'saved'" class="flex-1 flex items-center justify-center px-4 py-8">
                    <div class="text-center max-w-md">
                        <div class="mx-auto mb-6 flex h-20 w-20 items-center justify-center rounded-full bg-emerald-50 dark:bg-emerald-950/40">
                            <CheckCircle class="h-10 w-10 text-emerald-500" />
                        </div>
                        <h2 class="text-2xl font-bold text-slate-800 dark:text-slate-100 mb-2">
                            {{ $t('Import saved successfully') }}
                        </h2>
                        <p class="text-sm text-slate-500 dark:text-slate-400 mb-8">
                            {{ $t('The providers and materials have been saved to the database.') }}
                        </p>

                        <div v-if="saveSummary" class="grid grid-cols-2 gap-3 mb-8 text-left">
                            <div v-if="saveSummary.providers_created" class="px-4 py-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-200 dark:border-emerald-800/30">
                                <p class="text-2xl font-bold text-emerald-600 dark:text-emerald-400">{{ saveSummary.providers_created }}</p>
                                <p class="text-xs text-emerald-700 dark:text-emerald-300">{{ $t('providers created') }}</p>
                            </div>
                            <div v-if="saveSummary.providers_updated" class="px-4 py-3 rounded-xl bg-blue-50 dark:bg-blue-950/20 border border-blue-200 dark:border-blue-800/30">
                                <p class="text-2xl font-bold text-blue-600 dark:text-blue-400">{{ saveSummary.providers_updated }}</p>
                                <p class="text-xs text-blue-700 dark:text-blue-300">{{ $t('providers updated') }}</p>
                            </div>
                            <div v-if="saveSummary.materials_created" class="px-4 py-3 rounded-xl bg-amber-50 dark:bg-amber-950/20 border border-amber-200 dark:border-amber-800/30">
                                <p class="text-2xl font-bold text-amber-600 dark:text-amber-400">{{ saveSummary.materials_created }}</p>
                                <p class="text-xs text-amber-700 dark:text-amber-300">{{ $t('materials created') }}</p>
                            </div>
                            <div v-if="saveSummary.materials_linked" class="px-4 py-3 rounded-xl bg-indigo-50 dark:bg-indigo-950/20 border border-indigo-200 dark:border-indigo-800/30">
                                <p class="text-2xl font-bold text-indigo-600 dark:text-indigo-400">{{ saveSummary.materials_linked }}</p>
                                <p class="text-xs text-indigo-700 dark:text-indigo-300">{{ $t('materials linked') }}</p>
                            </div>
                        </div>

                        <button
                            @click="saveSummary = null; router.visit(route('import'))"
                            class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-indigo-600 text-white text-sm font-semibold shadow-sm hover:bg-indigo-700 transition-all active:scale-[0.98] cursor-pointer"
                        >
                            <CloudUpload class="w-4 h-4" />
                            {{ $t('New Import') }}
                        </button>
                    </div>
                </div>

            </div>
        </div>

        <Transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="translate-y-4 opacity-0"
            enter-to-class="translate-y-0 opacity-100"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="translate-y-0 opacity-100"
            leave-to-class="translate-y-4 opacity-0"
        >
            <div
                v-if="toast"
                class="fixed bottom-6 right-6 z-50 flex items-center gap-3 px-5 py-3.5 rounded-xl shadow-xl text-sm font-medium"
                :class="toast.type === 'success' ? 'bg-emerald-600 text-white' : 'bg-red-600 text-white'"
            >
                <CheckCircle v-if="toast.type === 'success'" class="w-5 h-5 shrink-0" />
                <AlertTriangle v-else class="w-5 h-5 shrink-0" />
                {{ toast.message }}
            </div>
        </Transition>

        <ConfirmationModal
            :show="showDeleteModal"
            :title="$t('Are you sure you want to delete this import?')"
            :message="$t('This action cannot be undone and the import session will be moved to the trash.')"
            :confirm-text="$t('Delete Import')"
            :cancel-text="$t('Cancel')"
            @close="showDeleteModal = false"
            @confirm="deleteSession"
        />
    </AuthenticatedLayout>
</template>
