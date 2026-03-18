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
    CloudUpload, FileText, Loader2, X, ArrowRight,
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

const sessionToDelete = ref(null);
const showDeleteModal = ref(false);

const currentView = computed(() => {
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
});

const generateSessionId = () =>
    'imp_' + crypto.randomUUID().replace(/-/g, '').substring(0, 12);

const ALLOWED_MIMES = [
    'application/pdf',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'text/csv',
];
const MAX_FILE_SIZE = 10 * 1024 * 1024;

const triggerFileInput = () => fileInput.value?.click();

const fileToBase64 = (file) => new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload  = () => resolve(reader.result.split(',')[1]);
    reader.onerror = () => reject(new Error('Error al leer fichero'));
    reader.readAsDataURL(file);
});

const addFiles = async (fileList) => {
    for (const file of fileList) {
        if (!ALLOWED_MIMES.includes(file.type)) {
            alert(trans('Only PDF, Excel or CSV files are accepted.') + ` (${file.name})`);
            continue;
        }
        if (file.size > MAX_FILE_SIZE) {
            alert(trans('The file exceeds the maximum size of 10 MB.') + ` (${file.name})`);
            continue;
        }
        if (selectedFiles.value.some(sf => sf.file.name === file.name && sf.file.size === file.size)) {
            continue;
        }
        try {
            const base64 = await fileToBase64(file);
            selectedFiles.value.push({ file, base64 });
        } catch {
            alert(trans('Failed to read the file. Please try again.') + ` (${file.name})`);
        }
    }
};

const handleFileChange = async (e) => {
    await addFiles(e.target.files);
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
const onDrop = async (e) => {
    e.preventDefault();
    isDragging.value = false;
    if (e.dataTransfer?.files?.length) {
        await addFiles(e.dataTransfer.files);
    }
};

const canProcess = computed(() => !isProcessing.value && selectedFiles.value.length > 0);

const fileExtension = (name) => name.split('.').pop()?.toLowerCase() || '';

const fileSizeLabel = (size) => {
    if (size < 1024) return `${size} B`;
    if (size < 1024 * 1024) return `${(size / 1024).toFixed(0)} KB`;
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
};

const processFiles = async () => {
    if (!canProcess.value) return;

    const files = [...selectedFiles.value];
    isProcessing.value = true;

    progressFiles.value = files.map((sf, idx) => ({
        index: idx + 1,
        file_name: sf.file.name,
        status: 'pending',
    }));
    progressStatus.value = 'processing';

    const payload = {
        session_id: sessionId.value,
        files: files.map(sf => ({
            data:      sf.base64,
            file_name: sf.file.name,
            mime_type: sf.file.type,
        })),
    };

    removeAllFiles();

    try {
        await axios.post(route('import.process'), payload);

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
                importResults.value = data.results || [];
                router.reload({ only: ['sessions'] });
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

const saveResults = async (editedResults) => {
    try {
        await axios.post(route('import.save', sessionId.value), {
            results: editedResults,
        });
        router.reload({ only: ['sessions'] });
    } catch (error) {
        alert(trans('Error saving import. Please try again.'));
    }
};

const createNewImport = () => router.visit(route('import'));
const confirmDeletion = (session) => { sessionToDelete.value = session; showDeleteModal.value = true; };
const deleteSession   = () => {
    if (!sessionToDelete.value) return;
    router.delete(route('import.destroy', sessionToDelete.value.session_id), {
        onSuccess: () => {
            if (sessionId.value === sessionToDelete.value.session_id) router.visit(route('import'));
            showDeleteModal.value = false;
            sessionToDelete.value = null;
        },
        preserveScroll: true,
        only: ['sessions'],
    });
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

        <div class="flex h-[calc(100vh-70px)] overflow-hidden">

            <ImportSidebar
                :sessions="sessions"
                :current-session-id="sessionId"
                @new-import="createNewImport"
                @delete="confirmDeletion"
            />

            <div class="flex-1 flex flex-col overflow-hidden">

                <div class="flex items-center gap-4 px-8 py-4 border-b border-slate-200 dark:border-white/5 bg-white/30 dark:bg-transparent backdrop-blur-md shrink-0">
                    <div class="relative">
                        <img :alt="agent.description" :src="agent.avatar"
                            class="h-12 w-12 rounded-xl object-cover ring-2 ring-white/10">
                        <div class="absolute -bottom-1 -right-1 h-3.5 w-3.5 rounded-full bg-emerald-500 border-2 border-white dark:border-[#0f172a]"></div>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold leading-none text-slate-800 dark:text-slate-100">
                            {{ agent.name }}
                        </h3>
                        <p class="text-xs text-slate-500 font-medium mt-1">{{ agent.description }}</p>
                    </div>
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
                                    <p class="text-sm font-medium text-slate-600 dark:text-slate-300">
                                        {{ $t('Select or drag PDFs here') }}
                                    </p>
                                    <p class="text-xs text-indigo-400 dark:text-indigo-500 mt-1.5">
                                        {{ $t('Supports multiple PDFs and Excel spreadsheets') }}
                                    </p>
                                </div>

                                <div v-else class="p-4 flex flex-col" @click.stop>
                                    <div class="space-y-2 max-h-[280px] overflow-y-auto overscroll-contain pr-1">
                                        <div
                                            v-for="(sf, idx) in selectedFiles"
                                            :key="sf.file.name + idx"
                                            class="flex items-center gap-3 px-4 py-3 rounded-xl bg-white dark:bg-white/5 border border-slate-200 dark:border-white/10 group transition-all hover:shadow-sm"
                                        >
                                            <div class="shrink-0 flex h-10 w-10 items-center justify-center rounded-lg text-xs font-bold uppercase"
                                                :class="{
                                                    'bg-red-50 dark:bg-red-950/30 text-red-500': fileExtension(sf.file.name) === 'pdf',
                                                    'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-600': ['xlsx','xls','csv'].includes(fileExtension(sf.file.name)),
                                                }">
                                                {{ fileExtension(sf.file.name) }}
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-medium text-slate-700 dark:text-slate-200 truncate">
                                                    {{ sf.file.name }}
                                                </p>
                                                <p class="text-xs text-slate-400 dark:text-slate-500">
                                                    {{ fileSizeLabel(sf.file.size) }}
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                @click.stop="removeFile(idx)"
                                                class="shrink-0 p-1.5 rounded-lg text-slate-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 transition-colors opacity-0 group-hover:opacity-100"
                                                :title="$t('Remove file')"
                                            >
                                                <X class="w-4 h-4" />
                                            </button>
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        @click.stop="triggerFileInput"
                                        class="mt-2 shrink-0 w-full flex items-center justify-center gap-2 py-2.5 rounded-xl border border-dashed border-slate-300 dark:border-white/15 text-xs text-slate-400 dark:text-slate-500 hover:text-indigo-500 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-600/40 transition-colors"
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
                                    {{ $t('Process with ValerIAn') }}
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
                        <ImportProgress
                            :files="progressFiles"
                            :status="progressStatus"
                        />
                    </div>
                </div>

                <div v-else-if="currentView === 'results'" class="flex-1 overflow-y-auto px-4 md:px-8 py-6">
                    <ImportResults
                        :results="importResults"
                        :session-id="sessionId"
                        @save="saveResults"
                    />
                </div>

            </div>
        </div>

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
