<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import axios from 'axios';
import { trans, trans_choice } from 'laravel-vue-i18n';
import ImportSidebar from '@/Components/Import/ImportSidebar.vue';
import ImportProgress from '@/Components/Import/ImportProgress.vue';
import ImportResults from '@/Components/Import/ImportResults.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import {
    CloudUpload, FileText, Loader2, X, ArrowRight, CheckCircle, Save, Search, ArrowUp, RefreshCw, AlertTriangle,
    Users, Package, Link2, Building2, BookmarkCheck,
} from 'lucide-vue-next';

const props = defineProps({
    sessions: Array,
    currentSessionId: String,
    initialProgress: Object,
    initialResults: Array,
    agent: { type: Object, required: true },
});

const sessionId = ref(props.currentSessionId || null);
const selectedFiles = ref([]);
const fileInput = ref(null);
const isDragging = ref(false);
const isProcessing = ref(false);

const progressFiles = ref(props.initialProgress?.import_files || []);
const progressStatus = ref(props.initialProgress?.status || null);
const pollTimer = ref(null);
const importResults = ref(props.initialResults || []);

const sessionToDelete = ref(null);
const showDeleteModal = ref(false);
const isSavingImport = ref(false);
const isSavingDraft  = ref(false);
const saveSummary    = ref(null);
const savePollTimer  = ref(null);  // ← timer para el polling del guardado async
const serverError = ref(null);
const searchFilter = ref('');
const importResultsRef = ref(null);
const lastFiles = ref(null);
const isRetrying = ref(false);
const isReanalyzing = ref(false);
const retryTimestamps = ref({});

const toast = ref(null);
let toastTimer = null;

const fileErrors = ref({});

const hasUnsavedChanges = ref(false);
const showLeaveConfirm = ref(false);
const pendingNavigationUrl = ref(null);
let bypassUnsavedCheck = false;
let removeInertiaListener = null;

const summaryModal = ref({ open: false, type: null });

const summaryModalConfig = {
    providers_created: {
        label: 'providers created',
        color: 'emerald',
        icon: 'building',
        fields: [
            { key: 'name',    label: 'Name' },
            { key: 'nif',     label: 'NIF' },
            { key: 'email',   label: 'Email' },
            { key: 'phone',   label: 'Phone' },
            { key: 'address', label: 'Address' },
            { key: 'website', label: 'Website' },
            { key: 'notes',   label: 'Notes' },
        ],
    },
    providers_updated: {
        label: 'providers updated',
        color: 'blue',
        icon: 'building',
        fields: [
            { key: 'name',    label: 'Name' },
            { key: 'nif',     label: 'NIF' },
            { key: 'email',   label: 'Email' },
            { key: 'phone',   label: 'Phone' },
            { key: 'address', label: 'Address' },
            { key: 'website', label: 'Website' },
            { key: 'notes',   label: 'Notes' },
        ],
    },
    materials_created: {
        label: 'materials created',
        color: 'amber',
        icon: 'package',
        fields: [
            { key: 'name',                 label: 'Name' },
            { key: 'model',                label: 'Model' },
            { key: 'description',          label: 'Description' },
            { key: 'color',                label: 'Color' },
            { key: 'dimensions',           label: 'Dimensions' },
            { key: 'unit',                 label: 'Unit' },
            { key: 'provider',             label: 'Provider' },
            { key: 'reference',            label: 'Reference' },
            { key: 'provider_description', label: 'Provider description' },
            { key: 'quantity',             label: 'Qty' },
            { key: 'discount',             label: 'Discount %' },
            { key: 'price',                label: 'Price €' },
        ],
    },
    materials_linked: {
        label: 'materials linked',
        color: 'indigo',
        icon: 'link',
        fields: [
            { key: 'name',                 label: 'Name' },
            { key: 'model',                label: 'Model' },
            { key: 'description',          label: 'Description' },
            { key: 'color',                label: 'Color' },
            { key: 'dimensions',           label: 'Dimensions' },
            { key: 'unit',                 label: 'Unit' },
            { key: 'provider',             label: 'Provider' },
            { key: 'reference',            label: 'Reference' },
            { key: 'provider_description', label: 'Provider description' },
            { key: 'quantity',             label: 'Qty' },
            { key: 'discount',             label: 'Discount %' },
            { key: 'price',                label: 'Price €' },
        ],
    },
};

const openSummaryModal = (type) => {
    const list = saveSummary.value?.lists?.[type];
    if (!list?.length) return;
    summaryModal.value = { open: true, type };
};

const closeSummaryModal = () => {
    summaryModal.value = { open: false, type: null };
};

const currentModalConfig = computed(() =>
    summaryModal.value.type ? summaryModalConfig[summaryModal.value.type] : null
);

const currentModalList = computed(() =>
    summaryModal.value.type ? (saveSummary.value?.lists?.[summaryModal.value.type] ?? []) : []
);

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

const isEditingResults = computed(() =>
    !saveSummary.value && (
        importResults.value.length > 0 ||
        ['completed', 'completed_with_errors', 'error'].includes(progressStatus.value)
    )
);

// Guardar valores originales para restaurarlos al desmontar
let originalBodyOverflow = '';
let originalHtmlOverflow = '';

// Altura medida dinámicamente del TopBar del AuthenticatedLayout, para anclar
// el contenedor del Import justo debajo con position:fixed.
const topBarHeight = ref(64);
let topBarResizeObserver = null;

const measureTopBar = () => {
    const topBar =
        document.querySelector('[data-topbar]') ||
        document.querySelector('header[role="banner"]') ||
        document.querySelector('nav') ||
        document.querySelector('header');
    if (topBar) {
        topBarHeight.value = topBar.offsetHeight;
    }
};

onMounted(() => {
    if (!sessionId.value) {
        sessionId.value = generateSessionId();
    }
    if (props.initialProgress?.status === 'processing') {
        startPolling();
    }

    window.addEventListener('beforeunload', handleBeforeUnload);

    // Bloquear scroll del viewport para que ningún focus(), teclado virtual,
    // overlay de modal o reflow pueda desplazar la página y arrastrar el
    // header fuera de la vista.
    originalBodyOverflow = document.body.style.overflow;
    originalHtmlOverflow = document.documentElement.style.overflow;
    document.body.style.overflow = 'hidden';
    document.documentElement.style.overflow = 'hidden';
    window.scrollTo(0, 0);

    // Medir la altura real del TopBar y observarla por si cambia (responsive,
    // cambio de tema, etc.). Así el contenedor fixed del Import siempre queda
    // perfectamente anclado debajo, sin asumir 65px.
    measureTopBar();
    const topBarEl =
        document.querySelector('[data-topbar]') ||
        document.querySelector('header[role="banner"]') ||
        document.querySelector('nav') ||
        document.querySelector('header');
    if (topBarEl && typeof ResizeObserver !== 'undefined') {
        topBarResizeObserver = new ResizeObserver(() => measureTopBar());
        topBarResizeObserver.observe(topBarEl);
    }
    window.addEventListener('resize', measureTopBar);

    removeInertiaListener = router.on('before', (event) => {
        if (bypassUnsavedCheck || !hasUnsavedChanges.value) return;

        const visit = event.detail.visit;

        // Partial reloads (router.reload({ only: ['sessions'] }), polling, etc.)
        // no son navegación real, sólo refrescan props. Permitirlos siempre.
        if (Array.isArray(visit.only) && visit.only.length > 0) return;

        // Reloads completos sobre la misma URL tampoco son una salida real.
        let targetPath = '';
        try {
            const u = visit.url instanceof URL
                ? visit.url
                : new URL(String(visit.url ?? ''), window.location.origin);
            targetPath = u.pathname;
        } catch { /* ignore */ }
        if (targetPath && targetPath === window.location.pathname) return;

        // Es una navegación real a otra ruta → confirmar con el usuario.
        const rawUrl = visit.url;
        pendingNavigationUrl.value =
            rawUrl instanceof URL ? rawUrl.href : (rawUrl ?? null);
        showLeaveConfirm.value = true;
        return false;
    });
});

onBeforeUnmount(() => {
    stopPolling();
    stopSavePolling();
    if (toastTimer) clearTimeout(toastTimer);
    window.removeEventListener('beforeunload', handleBeforeUnload);
    window.removeEventListener('resize', measureTopBar);
    if (removeInertiaListener) removeInertiaListener();
    if (topBarResizeObserver) topBarResizeObserver.disconnect();

    // Restaurar el overflow original del body/html
    document.body.style.overflow = originalBodyOverflow;
    document.documentElement.style.overflow = originalHtmlOverflow;
});

const handleBeforeUnload = (e) => {
    if (!hasUnsavedChanges.value) return;
    e.preventDefault();
    e.returnValue = '';
    return '';
};

const confirmLeave = () => {
    showLeaveConfirm.value = false;
    bypassUnsavedCheck = true;
    hasUnsavedChanges.value = false;
    const url = pendingNavigationUrl.value;
    pendingNavigationUrl.value = null;
    if (url) {
        router.visit(url);
    }
    setTimeout(() => { bypassUnsavedCheck = false; }, 200);
};

const cancelLeave = () => {
    showLeaveConfirm.value = false;
    pendingNavigationUrl.value = null;
};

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
        if (fileErrors.value[file.name]) {
            const next = { ...fileErrors.value };
            delete next[file.name];
            fileErrors.value = next;
        }
    }
};

const handleFileChange = (e) => {
    addFiles(e.target.files);
    if (fileInput.value) fileInput.value.value = '';
};

const removeFile = (index) => {
    const removed = selectedFiles.value[index];
    if (removed && fileErrors.value[removed.name]) {
        const next = { ...fileErrors.value };
        delete next[removed.name];
        fileErrors.value = next;
    }
    selectedFiles.value.splice(index, 1);
};

const removeAllFiles = () => {
    selectedFiles.value = [];
    fileErrors.value = {};
    if (fileInput.value) fileInput.value.value = '';
};

const onDragEnter = (e) => { e.preventDefault(); isDragging.value = true; };
const onDragOver = (e) => { e.preventDefault(); isDragging.value = true; };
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

const extractFileErrors = (errorsObj, sentFiles) => {
    const out = {};
    Object.keys(errorsObj || {}).forEach(key => {
        const m = key.match(/^files\.(\d+)$/);
        if (!m) return;
        const idx = parseInt(m[1], 10);
        const file = sentFiles[idx];
        if (file) {
            out[file.name] = (errorsObj[key]?.[0]) ?? trans('Invalid file.');
        }
    });
    return out;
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
        if (error.response?.status === 422 && error.response?.data?.errors) {
            const errs  = extractFileErrors(error.response.data.errors, files);
            const count = Object.keys(errs).length;

            selectedFiles.value   = files;
            fileErrors.value      = errs;
            progressFiles.value   = [];
            progressStatus.value  = null;

            showToast('error', trans_choice(':count file was rejected|:count files were rejected', count, { count }));
        } else {
            progressStatus.value = 'error';
            progressFiles.value = progressFiles.value.map(f => ({
                ...f,
                status: 'error',
                error: error.response?.data?.error ?? trans('Server error.'),
            }));
            showToast('error', trans('Server error.'));
        }
        isProcessing.value = false;
    }
};

const retryFailedFiles = async () => {
    if (!failedFiles.value.length || isRetrying.value) return;
    isRetrying.value = true;
    serverError.value = null;

    const filesToRetry = failedFiles.value;

    const now = new Date().toISOString();
    for (const f of filesToRetry) retryTimestamps.value[f.name] = now;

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
        if (error.response?.status === 422 && error.response?.data?.errors) {
            const errs  = extractFileErrors(error.response.data.errors, filesToRetry);
            const count = Object.keys(errs).length;

            progressFiles.value = progressFiles.value.map(pf => {
                if (errs[pf.file_name]) {
                    return { ...pf, status: 'error', error: errs[pf.file_name] };
                }
                return pf;
            });
            progressStatus.value = progressFiles.value.some(f => f.status === 'completed')
                ? 'completed_with_errors'
                : 'error';

            showToast('error', trans_choice(':count file was rejected|:count files were rejected', count, { count }));
        } else {
            progressStatus.value = progressFiles.value.some(f => f.status === 'completed')
                ? 'completed_with_errors'
                : 'error';
            progressFiles.value = progressFiles.value.map(f =>
                f.status === 'pending' ? { ...f, status: 'error', error: error.response?.data?.error ?? trans('Server error.') } : f
            );
            showToast('error', trans('Server error.'));
        }
    } finally {
        isRetrying.value = false;
    }
};

const startPolling = () => {
    stopPolling();
    pollTimer.value = setInterval(async () => {
        try {
            const { data } = await axios.get(route('import.progress', sessionId.value));

            progressFiles.value = (data.import_files || []).map(f => {
                const rt = retryTimestamps.value[f.file_name];
                if (!rt) return f;
                const retryMs = new Date(rt).getTime();
                const fileMs = f.created_at ? new Date(f.created_at).getTime() : 0;
                if (retryMs > fileMs) return { ...f, created_at: rt };
                delete retryTimestamps.value[f.file_name];
                return f;
            });
            progressStatus.value = data.status || 'processing';

            if (['completed', 'completed_with_errors', 'error', 'cancelled'].includes(data.status)) {
                stopPolling();
                isProcessing.value = false;
                isReanalyzing.value = false;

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
        provider: {
            name: r.extracted_provider?.name || '',
            nif: r.extracted_provider?.nif || null,
            email: r.extracted_provider?.email || null,
            phone: r.extracted_provider?.phone || null,
            address: r.extracted_provider?.address || null,
            website: r.extracted_provider?.website || null,
            contact: r.extracted_provider?.contact || null,
        },
        metadata: r.metadata || {},
        materials: (r.materials || []).map(m => ({
            action: m.action,
            selected_match: m.selected_match || null,
            proposed_name: m.proposed_name || null,
            name: m.name || null,
            model: m.model || null,
            provider_description: m.provider_description || null,
            material_description: m.material_description || null,
            reference: m.reference || null,
            color: m.color || null,
            dimensions: m.dimensions || null,
            keyword: m.keyword || null,
            keywords: m.keywords || [],
            unit: m.unit || null,
            quantity: m.quantity ?? null,
            price: m.price ?? null,
            total_price: m.total_price ?? null,
            discount: m.discount ?? null,
        })),
    }));

// Detiene el polling del guardado y limpia el timer
const stopSavePolling = () => {
    if (savePollTimer.value) {
        clearInterval(savePollTimer.value);
        savePollTimer.value = null;
    }
};

const saveResults = async (editedResults) => {
    if (isSavingImport.value) return;
    isSavingImport.value = true;
    serverError.value = null;

    // 1. POST → el backend responde 202 inmediatamente y encola el job.
    //    El botón "Guardar" ya muestra spinner porque isSavingImport === true.
    try {
        await axios.post(route('import.save', sessionId.value), {
            results: mapResultsPayload(editedResults),
        });
    } catch (error) {
        // 422 con errores de validación → marcar campos en rojo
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
        isSavingImport.value = false;
        return;
    }

    // 2. Polling a save-status cada 2s hasta que el job termine.
    //    isSavingImport se mantiene true → spinner activo todo el tiempo.
    savePollTimer.value = setInterval(async () => {
        try {
            const { data } = await axios.get(route('import.save-status', sessionId.value));

            if (data.status === 'saved') {
                stopSavePolling();
                isSavingImport.value = false;
                importResultsRef.value?.markPristine();
                hasUnsavedChanges.value = false;
                saveSummary.value    = data.summary;
                importResults.value  = [];
                progressStatus.value = 'saved';
                bypassUnsavedCheck = true;
                router.reload({
                    only: ['sessions'],
                    preserveState: true,
                    preserveScroll: true,
                    onFinish: () => { bypassUnsavedCheck = false; },
                });
            }

            if (data.status === 'save_error') {
                stopSavePolling();
                isSavingImport.value = false;
                serverError.value    = data.error ?? trans('Error saving import. Please try again.');
            }
            // status === 'saving' → esperar siguiente tick
        } catch {
            // Error de red puntual — ignorar y reintentar en el próximo tick
        }
    }, 2000);
};

const mapDraftPayload = (editedResults) =>
    editedResults.map(r => ({
        provider: {
            name: r.extracted_provider?.name || '',
            nif: r.extracted_provider?.nif || null,
            email: r.extracted_provider?.email || null,
            phone: r.extracted_provider?.phone || null,
            address: r.extracted_provider?.address || null,
            website: r.extracted_provider?.website || null,
            contact: r.extracted_provider?.contact || null,
        },
        metadata: r.metadata || {},
        materials: (r.materials || []).map(m => ({
            action: m.action,
            selected_match: m.selected_match || null,
            selected_match_name: m.selected_match_name || null,
            original_match: m.original_match,
            has_match: m.original_match,
            proposed_name: m.proposed_name || null,
            name: m.name || null,
            model: m.model || null,
            provider_description: m.provider_description || null,
            material_description: m.material_description || null,
            reference: m.reference || null,
            color: m.color || null,
            dimensions: m.dimensions || null,
            keyword: m.keyword || null,
            keywords: m.keywords || [],
            unit: m.unit || null,
            quantity: m.quantity ?? null,
            price: m.price ?? null,
            total_price: m.total_price ?? null,
            discount: m.discount ?? null,
            index: m.index ?? null,
        })),
    }));

const saveDraft = async () => {
    if (isSavingDraft.value) return;
    const editedResults = importResultsRef.value?.getResults?.();
    if (!editedResults) return;

    isSavingDraft.value = true;
    try {
        await axios.patch(route('import.draft', sessionId.value), {
            results: mapDraftPayload(editedResults),
        });
        importResultsRef.value?.markPristine();
        hasUnsavedChanges.value = false;
        showToast('success', trans('Draft saved successfully.'));
    } catch {
        showToast('error', trans('Error saving draft. Please try again.'));
    } finally {
        isSavingDraft.value = false;
    }
};

const removeResultFile = async (fileIndex) => {
    try {
        const { data } = await axios.delete(route('import.remove-file', { sessionId: sessionId.value, fileIndex }));
        progressFiles.value = progressFiles.value.filter(f => f.index !== fileIndex);
        importResults.value = importResults.value.filter(r => r._file_index !== fileIndex);
        if (data.session_deleted) {
            bypassUnsavedCheck = true;
            hasUnsavedChanges.value = false;
            router.visit(route('import'));
        } else {
            router.reload({ only: ['sessions'], preserveState: true, preserveScroll: true });
        }
    } catch {
        showToast('error', trans('Error removing file. Please try again.'));
    }
};

const reanalyzeFile = async (fileIndex) => {
    // Auto-save draft to preserve edits on the other files
    const editedResults = importResultsRef.value?.getResults?.();
    if (editedResults?.length) {
        try {
            await axios.patch(route('import.draft', sessionId.value), {
                results: mapDraftPayload(editedResults),
            });
            importResultsRef.value?.markPristine();
            hasUnsavedChanges.value = false;
        } catch { /* silently ignore */ }
    }

    isReanalyzing.value = true;
    try {
        await axios.post(route('import.reanalyze', { sessionId: sessionId.value, fileIndex }));
        importResults.value = importResults.value.filter(r => r._file_index !== fileIndex);
        const target = progressFiles.value.find(f => f.index === fileIndex);
        if (target) retryTimestamps.value[target.file_name] = new Date().toISOString();
        progressFiles.value = progressFiles.value.map(f =>
            f.index === fileIndex ? { ...f, status: 'pending' } : f
        );
        progressStatus.value = 'processing';
        startPolling();
    } catch {
        isReanalyzing.value = false;
        showToast('error', trans('Error queuing re-analysis. Please try again.'));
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

        <div
            :style="{ top: `${topBarHeight}px` }"
            class="fixed left-0 right-0 bottom-0 flex flex-col md:flex-row overflow-hidden bg-slate-100 dark:bg-transparent z-10">

            <ImportSidebar :sessions="sessions" :current-session-id="sessionId" @new-import="createNewImport"
                @delete="confirmDeletion" />

            <div class="flex-1 flex flex-col overflow-hidden min-w-0 min-h-0">

                <div
                    class="sticky top-0 z-30 flex items-center gap-4 px-4 md:px-8 py-4 border-b border-slate-200 dark:border-white/5 bg-white dark:bg-slate-900 shadow-sm dark:shadow-none shrink-0">
                    <div class="relative shrink-0">
                        <img :alt="agent.description" :src="agent.avatar"
                            class="h-12 w-12 rounded-xl object-cover ring-2 ring-slate-200 dark:ring-white/10">
                        <div
                            class="absolute -bottom-1 -right-1 h-3.5 w-3.5 rounded-full bg-emerald-500 border-2 border-white dark:border-[#0f172a]">
                        </div>
                    </div>
                    <div class="shrink-0">
                        <h3 class="text-lg font-bold leading-none text-slate-800 dark:text-slate-100">
                            {{ agent.name }}
                        </h3>
                        <p class="text-xs text-slate-500 font-medium mt-1">{{ agent.description }}</p>
                    </div>

                    <template v-if="isEditingResults">
                        <div class="flex-1 max-w-md mx-auto">
                            <div class="relative">
                                <Search
                                    class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400 pointer-events-none" />
                                <input v-model="searchFilter" type="text"
                                    :placeholder="$t('Filter by material name...')"
                                    class="w-full h-9 pl-9 pr-8 text-sm rounded-xl border border-slate-300 dark:border-white/10 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-400/60 outline-none transition-all" />
                                <button v-if="searchFilter" @click="searchFilter = ''"
                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 p-0.5 rounded text-slate-400 hover:text-slate-600 transition-colors cursor-pointer">
                                    <X class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>
                        <button v-if="importResultsRef?.showScrollTop" @click="importResultsRef?.scrollToTop()"
                            class="shrink-0 flex h-10 w-10 items-center justify-center rounded-xl border border-slate-300 dark:border-white/10 text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-white/10 transition-all cursor-pointer"
                            :title="$t('Scroll to top')">
                            <ArrowUp class="w-4 h-4" />
                        </button>
                        <button @click="saveDraft" :disabled="isSavingDraft || isSavingImport || isReanalyzing"
                            class="shrink-0 flex items-center gap-2 px-4 h-10 rounded-xl border border-slate-300 dark:border-white/10 bg-white dark:bg-white/5 text-slate-600 dark:text-slate-300 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-white/10 transition-all active:scale-[0.98] disabled:opacity-50 cursor-pointer"
                            :title="$t('Save draft — keeps your changes without committing to the database')">
                            <Loader2 v-if="isSavingDraft" class="w-4 h-4 animate-spin" />
                            <BookmarkCheck v-else class="w-4 h-4" />
                            {{ isSavingDraft ? $t('Saving...') : $t('Save Draft') }}
                        </button>
                        <button @click="importResultsRef?.triggerSave()" :disabled="isSavingImport || isSavingDraft || isReanalyzing"
                            class="shrink-0 flex items-center gap-2 px-5 h-10 rounded-xl bg-indigo-600 text-white text-sm font-semibold shadow-sm hover:bg-indigo-700 transition-all active:scale-[0.98] disabled:opacity-50 cursor-pointer">
                            <Loader2 v-if="isSavingImport" class="w-4 h-4 animate-spin" />
                            <Save v-else class="w-4 h-4" />
                            {{ isSavingImport ? $t('Saving...') : $t('Save Import') }}
                        </button>
                    </template>
                </div>

                <div v-if="currentView === 'upload'" class="flex-1 flex flex-col overflow-y-auto min-h-0 bg-slate-50 dark:bg-transparent">
                    <div class="flex-1 flex items-center justify-center px-4 py-8">
                        <div class="w-full max-w-xl">

                            <div class="text-center mb-8">
                                <div
                                    class="mx-auto mb-5 flex h-20 w-20 items-center justify-center rounded-full bg-indigo-100 dark:bg-indigo-950/40">
                                    <CloudUpload class="h-10 w-10 text-indigo-500 dark:text-indigo-400" />
                                </div>
                                <h2 class="text-2xl font-bold text-slate-800 dark:text-slate-100">
                                    {{ $t('Upload Supplier Documents') }}
                                </h2>
                                <p
                                    class="mt-2 text-sm text-slate-500 dark:text-slate-400 leading-relaxed max-w-md mx-auto">
                                    {{ $t('Drag multiple files. ValerIAn will group them by supplier automatically.') }}
                                </p>
                            </div>

                            <div class="relative rounded-2xl border-2 border-dashed transition-all duration-200 cursor-pointer"
                                :class="isDragging
                                    ? 'border-indigo-400 bg-indigo-50/60 dark:bg-indigo-950/30 scale-[1.01]'
                                    : 'border-slate-300 dark:border-white/15 bg-white dark:bg-white/[0.02] hover:border-indigo-300 dark:hover:border-indigo-600/40 hover:bg-indigo-50/30 dark:hover:bg-indigo-950/20'"
                                @click="triggerFileInput" @dragenter="onDragEnter" @dragover="onDragOver"
                                @dragleave="onDragLeave" @drop="onDrop">
                                <input type="file" ref="fileInput" class="hidden" accept=".xlsx,.xls,.pdf,.csv" multiple
                                    @change="handleFileChange">

                                <div v-if="selectedFiles.length === 0"
                                    class="flex flex-col items-center justify-center py-12 px-6">
                                    <FileText class="h-12 w-12 text-slate-400 dark:text-slate-600 mb-4" />
                                    <p class="text-sm font-medium text-slate-600 dark:text-slate-300 text-center">
                                        {{ $t('Select or drag PDFs here') }}
                                    </p>
                                    <p class="text-xs text-indigo-400 dark:text-indigo-500 mt-1.5 text-center">
                                        {{ $t('Supports multiple PDFs and Excel spreadsheets') }}
                                    </p>
                                </div>

                                <div v-else class="p-4 flex flex-col" @click.stop>
                                    <div
                                        class="flex items-center justify-between px-1 pb-2 border-b border-slate-200 dark:border-white/5 mb-2">
                                        <span class="text-xs font-semibold text-slate-600 dark:text-slate-300">
                                            {{ selectedFiles.length }} {{ selectedFiles.length === 1 ? $t('file ready')
                                            :
                                            $t('files ready') }}
                                        </span>
                                        <button type="button" @click.stop="removeAllFiles"
                                            class="text-xs text-slate-400 hover:text-red-500 transition-colors cursor-pointer">
                                            {{ $t('Remove all') }}
                                        </button>
                                    </div>

                                    <div class="space-y-2 max-h-[280px] overflow-y-auto overscroll-contain pr-1">
                                        <div v-for="(file, idx) in selectedFiles" :key="file.name + idx"
                                            class="flex items-center gap-3 px-4 py-3 rounded-xl group transition-all hover:shadow-sm border"
                                            :class="fileErrors[file.name]
                                                ? 'bg-red-50 dark:bg-red-950/20 border-red-300 dark:border-red-800/50'
                                                : 'bg-white dark:bg-white/5 border-slate-200 dark:border-white/10'">
                                            <div class="shrink-0 flex h-10 w-10 items-center justify-center rounded-lg text-xs font-bold uppercase"
                                                :class="{
                                                    'bg-red-100 dark:bg-red-950/30 text-red-500': fileExtension(file.name) === 'pdf' && !fileErrors[file.name],
                                                    'bg-emerald-100 dark:bg-emerald-950/30 text-emerald-600': ['xlsx', 'xls', 'csv'].includes(fileExtension(file.name)) && !fileErrors[file.name],
                                                    'bg-red-200 dark:bg-red-900/40 text-red-700 dark:text-red-400': fileErrors[file.name],
                                                }">
                                                <AlertTriangle v-if="fileErrors[file.name]" class="w-5 h-5" />
                                                <span v-else>{{ fileExtension(file.name) }}</span>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-medium truncate"
                                                    :class="fileErrors[file.name]
                                                        ? 'text-red-700 dark:text-red-300'
                                                        : 'text-slate-700 dark:text-slate-200'">
                                                    {{ file.name }}
                                                </p>
                                                <p v-if="fileErrors[file.name]"
                                                    class="text-xs text-red-600 dark:text-red-400 truncate mt-0.5"
                                                    :title="fileErrors[file.name]">
                                                    {{ fileErrors[file.name] }}
                                                </p>
                                                <p v-else class="text-xs text-slate-400 dark:text-slate-500">
                                                    {{ fileSizeLabel(file.size) }}
                                                </p>
                                            </div>
                                            <button type="button" @click.stop="removeFile(idx)"
                                                class="shrink-0 p-1.5 rounded-lg transition-colors cursor-pointer"
                                                :class="fileErrors[file.name]
                                                    ? 'text-red-500 hover:text-red-700 hover:bg-red-100 dark:hover:bg-red-950/40 opacity-100'
                                                    : 'text-slate-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 opacity-0 group-hover:opacity-100'"
                                                :title="$t('Remove file')">
                                                <X class="w-4 h-4" />
                                            </button>
                                        </div>
                                    </div>

                                    <button type="button" @click.stop="triggerFileInput"
                                        class="mt-2 shrink-0 w-full flex items-center justify-center gap-2 py-2.5 rounded-xl border border-dashed border-slate-300 dark:border-white/15 text-xs text-slate-400 dark:text-slate-500 hover:text-indigo-500 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-600/40 transition-colors cursor-pointer">
                                        <CloudUpload class="w-3.5 h-3.5" />
                                        {{ $t('Add more files') }}
                                    </button>
                                </div>
                            </div>

                            <button type="button" @click="processFiles" :disabled="!canProcess"
                                class="mt-6 w-full flex items-center justify-center gap-2 h-14 rounded-2xl text-sm font-semibold transition-all duration-200 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                                :class="canProcess
                                    ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-500/25 hover:bg-indigo-700 hover:shadow-indigo-500/40 hover:scale-[1.01] active:scale-[0.99]'
                                    : 'bg-slate-200 dark:bg-white/10 text-slate-400 dark:text-slate-500'">
                                <Loader2 v-if="isProcessing" class="animate-spin w-5 h-5" />
                                <template v-else>
                                    {{ $t('Process') }}
                                    <span v-if="selectedFiles.length > 0"
                                        class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-white/20 text-xs font-bold">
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

                <div v-else-if="currentView === 'processing'" class="flex-1 overflow-y-auto min-h-0 bg-slate-50 dark:bg-transparent">
                    <div class="w-full max-w-2xl mx-auto px-4 md:px-8 py-8">
                        <ImportProgress :files="progressFiles" :status="progressStatus" />
                    </div>
                </div>

                <div v-else-if="currentView === 'results'" class="flex-1 overflow-y-auto min-h-0 px-4 md:px-8 py-6 bg-slate-50 dark:bg-transparent">
                    <div v-if="failedFiles.length"
                        class="mb-6 flex flex-col sm:flex-row sm:items-center gap-3 px-4 py-3.5 rounded-xl bg-amber-100/80 dark:bg-amber-950/20 border border-amber-300 dark:border-amber-800/30">
                        <AlertTriangle class="w-5 h-5 text-amber-500 shrink-0" />
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-semibold text-amber-800 dark:text-amber-300">
                                {{ failedFiles.length }} {{ failedFiles.length === 1 ? $t('file failed to process') : $t('files failed to process') }}
                            </p>
                            <p class="text-xs text-amber-700 dark:text-amber-400 mt-0.5 truncate">
                                {{failedFiles.map(f => f.name).join(', ')}}
                            </p>
                        </div>
                        <button @click="retryFailedFiles" :disabled="isRetrying"
                            class="shrink-0 flex items-center gap-2 px-4 py-2 rounded-xl bg-amber-500 text-white text-sm font-semibold hover:bg-amber-600 transition-all active:scale-[0.98] disabled:opacity-50 cursor-pointer">
                            <Loader2 v-if="isRetrying" class="w-4 h-4 animate-spin" />
                            <RefreshCw v-else class="w-4 h-4" />
                            {{ $t('Retry failed') }}
                        </button>
                    </div>
                    <ImportResults ref="importResultsRef" :results="importResults" :session-id="sessionId"
                        :is-saving="isSavingImport" :server-error="serverError" :search-filter="searchFilter"
                        @save="saveResults" @clear-error="serverError = null"
                        @clear-filter="searchFilter = ''"
                        @update:dirty="hasUnsavedChanges = $event"
                        @reanalyze="reanalyzeFile"
                        @remove-result="removeResultFile" />
                </div>

                <div v-else-if="currentView === 'saved'" class="flex-1 overflow-y-auto min-h-0 px-4 py-8 bg-slate-50 dark:bg-transparent">
                    <div class="max-w-lg mx-auto">
                        <div class="text-center mb-8">
                            <div
                                class="mx-auto mb-6 flex h-20 w-20 items-center justify-center rounded-full bg-emerald-100 dark:bg-emerald-950/40">
                                <CheckCircle class="h-10 w-10 text-emerald-500" />
                            </div>
                            <h2 class="text-2xl font-bold text-slate-800 dark:text-slate-100 mb-2">
                                {{ $t('Import saved successfully') }}
                            </h2>
                            <p class="text-sm text-slate-500 dark:text-slate-400">
                                {{ $t('The providers and materials have been saved to the database.') }}
                            </p>
                        </div>

                        <div v-if="saveSummary" class="grid grid-cols-2 gap-3 mb-8">
                            <button v-if="saveSummary.providers_created"
                                @click="openSummaryModal('providers_created')"
                                class="group text-left px-4 py-4 rounded-xl bg-emerald-100/70 dark:bg-emerald-950/20 border border-emerald-300 dark:border-emerald-800/30 transition-all hover:bg-emerald-200/70 dark:hover:bg-emerald-950/40 hover:shadow-sm hover:scale-[1.02] active:scale-[0.99] cursor-pointer"
                                :class="saveSummary.lists?.providers_created?.length ? '' : 'opacity-70 cursor-default'">
                                <div class="flex items-start justify-between mb-2">
                                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-200 dark:bg-emerald-900/50">
                                        <Building2 class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                                    </div>
                                    <span v-if="saveSummary.lists?.providers_created?.length"
                                        class="text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 opacity-0 group-hover:opacity-100 transition-opacity">
                                        {{ $t('Ver detalle') }} →
                                    </span>
                                </div>
                                <p class="text-3xl font-black text-emerald-600 dark:text-emerald-400">{{ saveSummary.providers_created }}</p>
                                <p class="text-xs font-medium text-emerald-700 dark:text-emerald-300 mt-0.5">{{ $t('providers created') }}</p>
                            </button>

                            <button v-if="saveSummary.providers_updated"
                                @click="openSummaryModal('providers_updated')"
                                class="group text-left px-4 py-4 rounded-xl bg-blue-100/70 dark:bg-blue-950/20 border border-blue-300 dark:border-blue-800/30 transition-all hover:bg-blue-200/70 dark:hover:bg-blue-950/40 hover:shadow-sm hover:scale-[1.02] active:scale-[0.99] cursor-pointer"
                                :class="saveSummary.lists?.providers_updated?.length ? '' : 'opacity-70 cursor-default'">
                                <div class="flex items-start justify-between mb-2">
                                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-200 dark:bg-blue-900/50">
                                        <Building2 class="w-4 h-4 text-blue-600 dark:text-blue-400" />
                                    </div>
                                    <span v-if="saveSummary.lists?.providers_updated?.length"
                                        class="text-[10px] font-semibold text-blue-600 dark:text-blue-400 opacity-0 group-hover:opacity-100 transition-opacity">
                                        {{ $t('Ver detalle') }} →
                                    </span>
                                </div>
                                <p class="text-3xl font-black text-blue-600 dark:text-blue-400">{{ saveSummary.providers_updated }}</p>
                                <p class="text-xs font-medium text-blue-700 dark:text-blue-300 mt-0.5">{{ $t('providers updated') }}</p>
                            </button>

                            <button v-if="saveSummary.materials_created"
                                @click="openSummaryModal('materials_created')"
                                class="group text-left px-4 py-4 rounded-xl bg-amber-100/70 dark:bg-amber-950/20 border border-amber-300 dark:border-amber-800/30 transition-all hover:bg-amber-200/70 dark:hover:bg-amber-950/40 hover:shadow-sm hover:scale-[1.02] active:scale-[0.99] cursor-pointer"
                                :class="saveSummary.lists?.materials_created?.length ? '' : 'opacity-70 cursor-default'">
                                <div class="flex items-start justify-between mb-2">
                                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-amber-200 dark:bg-amber-900/50">
                                        <Package class="w-4 h-4 text-amber-600 dark:text-amber-400" />
                                    </div>
                                    <span v-if="saveSummary.lists?.materials_created?.length"
                                        class="text-[10px] font-semibold text-amber-600 dark:text-amber-400 opacity-0 group-hover:opacity-100 transition-opacity">
                                        {{ $t('Ver detalle') }} →
                                    </span>
                                </div>
                                <p class="text-3xl font-black text-amber-600 dark:text-amber-400">{{ saveSummary.materials_created }}</p>
                                <p class="text-xs font-medium text-amber-700 dark:text-amber-300 mt-0.5">{{ $t('materials created') }}</p>
                            </button>

                            <button v-if="saveSummary.materials_linked"
                                @click="openSummaryModal('materials_linked')"
                                class="group text-left px-4 py-4 rounded-xl bg-indigo-100/70 dark:bg-indigo-950/20 border border-indigo-300 dark:border-indigo-800/30 transition-all hover:bg-indigo-200/70 dark:hover:bg-indigo-950/40 hover:shadow-sm hover:scale-[1.02] active:scale-[0.99] cursor-pointer"
                                :class="saveSummary.lists?.materials_linked?.length ? '' : 'opacity-70 cursor-default'">
                                <div class="flex items-start justify-between mb-2">
                                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-200 dark:bg-indigo-900/50">
                                        <Link2 class="w-4 h-4 text-indigo-600 dark:text-indigo-400" />
                                    </div>
                                    <span v-if="saveSummary.lists?.materials_linked?.length"
                                        class="text-[10px] font-semibold text-indigo-600 dark:text-indigo-400 opacity-0 group-hover:opacity-100 transition-opacity">
                                        {{ $t('Ver detalle') }} →
                                    </span>
                                </div>
                                <p class="text-3xl font-black text-indigo-600 dark:text-indigo-400">{{ saveSummary.materials_linked }}</p>
                                <p class="text-xs font-medium text-indigo-700 dark:text-indigo-300 mt-0.5">{{ $t('materials linked') }}</p>
                            </button>
                        </div>

                        <div class="text-center">
                            <button @click="saveSummary = null; router.visit(route('import'))"
                                class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-indigo-600 text-white text-sm font-semibold shadow-sm hover:bg-indigo-700 transition-all active:scale-[0.98] cursor-pointer">
                                <CloudUpload class="w-4 h-4" />
                                {{ $t('New Import') }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Modal detalle de resumen -->
                <Teleport to="body">
                    <Transition
                        enter-active-class="transition duration-200 ease-out"
                        enter-from-class="opacity-0"
                        enter-to-class="opacity-100"
                        leave-active-class="transition duration-150 ease-in"
                        leave-from-class="opacity-100"
                        leave-to-class="opacity-0">
                        <div v-if="summaryModal.open"
                            class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-6 bg-black/40 backdrop-blur-sm"
                            @click.self="closeSummaryModal">
                            <Transition
                                enter-active-class="transition duration-200 ease-out"
                                enter-from-class="opacity-0 scale-95 translate-y-2"
                                enter-to-class="opacity-100 scale-100 translate-y-0"
                                leave-active-class="transition duration-150 ease-in"
                                leave-from-class="opacity-100 scale-100 translate-y-0"
                                leave-to-class="opacity-0 scale-95 translate-y-2">
                                <div v-if="summaryModal.open && currentModalConfig"
                                    class="w-full max-w-[96vw] xl:max-w-[90vw] h-[90vh] flex flex-col bg-white dark:bg-slate-800 rounded-2xl shadow-2xl overflow-hidden">

                                    <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-white/5"
                                        :class="{
                                            'bg-emerald-50 dark:bg-emerald-950/30': currentModalConfig.color === 'emerald',
                                            'bg-blue-50 dark:bg-blue-950/30':    currentModalConfig.color === 'blue',
                                            'bg-amber-50 dark:bg-amber-950/30':  currentModalConfig.color === 'amber',
                                            'bg-indigo-50 dark:bg-indigo-950/30': currentModalConfig.color === 'indigo',
                                        }">
                                        <div class="flex items-center gap-3">
                                            <div class="flex h-9 w-9 items-center justify-center rounded-xl"
                                                :class="{
                                                    'bg-emerald-100 dark:bg-emerald-900/40': currentModalConfig.color === 'emerald',
                                                    'bg-blue-100 dark:bg-blue-900/40':    currentModalConfig.color === 'blue',
                                                    'bg-amber-100 dark:bg-amber-900/40':  currentModalConfig.color === 'amber',
                                                    'bg-indigo-100 dark:bg-indigo-900/40': currentModalConfig.color === 'indigo',
                                                }">
                                                <Building2 v-if="currentModalConfig.icon === 'building'" class="w-4 h-4"
                                                    :class="{
                                                        'text-emerald-600 dark:text-emerald-400': currentModalConfig.color === 'emerald',
                                                        'text-blue-600 dark:text-blue-400':    currentModalConfig.color === 'blue',
                                                    }" />
                                                <Package v-else-if="currentModalConfig.icon === 'package'" class="w-4 h-4 text-amber-600 dark:text-amber-400" />
                                                <Link2  v-else-if="currentModalConfig.icon === 'link'"    class="w-4 h-4 text-indigo-600 dark:text-indigo-400" />
                                            </div>
                                            <div>
                                                <p class="font-bold text-slate-800 dark:text-slate-100">
                                                    {{ $t(currentModalConfig.label) }}
                                                </p>
                                                <p class="text-xs font-medium"
                                                    :class="{
                                                        'text-emerald-600 dark:text-emerald-400': currentModalConfig.color === 'emerald',
                                                        'text-blue-600 dark:text-blue-400':    currentModalConfig.color === 'blue',
                                                        'text-amber-600 dark:text-amber-400':  currentModalConfig.color === 'amber',
                                                        'text-indigo-600 dark:text-indigo-400': currentModalConfig.color === 'indigo',
                                                    }">
                                                    {{ currentModalList.length }} {{ $t('records') }}
                                                </p>
                                            </div>
                                        </div>
                                        <button @click="closeSummaryModal"
                                            class="p-2 rounded-xl text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10 transition-colors cursor-pointer">
                                            <X class="w-4 h-4" />
                                        </button>
                                    </div>

                                    <div class="flex-1 overflow-auto min-h-0">
                                        <table class="w-full text-sm border-collapse" style="min-width: max-content;">
                                            <thead class="sticky top-0 bg-slate-50 dark:bg-slate-700/60 border-b border-slate-200 dark:border-white/5 z-10">
                                                <tr>
                                                    <th class="text-left px-4 py-2.5 text-xs font-semibold text-slate-400 dark:text-slate-500 w-8 shrink-0">#</th>
                                                    <th v-for="field in currentModalConfig.fields" :key="field.key"
                                                        class="text-left px-4 py-2.5 text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider whitespace-nowrap">
                                                        {{ $t(field.label) }}
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100 dark:divide-white/[0.04]">
                                                <tr v-for="(item, idx) in currentModalList" :key="item.id ?? idx"
                                                    :class="idx % 2 === 0 ? 'bg-white dark:bg-transparent' : 'bg-slate-50/70 dark:bg-white/[0.02]'"
                                                    class="hover:bg-indigo-50/50 dark:hover:bg-white/[0.04] transition-colors">
                                                    <td class="px-4 py-3 text-xs text-slate-400 dark:text-slate-500 tabular-nums font-medium">
                                                        {{ idx + 1 }}
                                                    </td>
                                                    <td v-for="field in currentModalConfig.fields" :key="field.key"
                                                        class="px-4 py-3 text-slate-700 dark:text-slate-200 whitespace-nowrap max-w-[220px]">
                                                        <span v-if="item[field.key]"
                                                            class="block truncate"
                                                            :title="String(item[field.key])">
                                                            {{ item[field.key] }}
                                                        </span>
                                                        <span v-else class="text-slate-300 dark:text-slate-600">—</span>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>

                                    <div class="px-6 py-3 border-t border-slate-100 dark:border-white/5 bg-slate-50/50 dark:bg-white/[0.02] flex justify-end">
                                        <button @click="closeSummaryModal"
                                            class="px-4 py-2 rounded-xl bg-slate-800 dark:bg-white text-white dark:text-slate-900 text-sm font-semibold hover:bg-slate-700 dark:hover:bg-slate-100 transition-colors cursor-pointer">
                                            {{ $t('Close') }}
                                        </button>
                                    </div>
                                </div>
                            </Transition>
                        </div>
                    </Transition>
                </Teleport>

            </div>
        </div>

        <Transition enter-active-class="transition duration-300 ease-out" enter-from-class="translate-y-4 opacity-0"
            enter-to-class="translate-y-0 opacity-100" leave-active-class="transition duration-200 ease-in"
            leave-from-class="translate-y-0 opacity-100" leave-to-class="translate-y-4 opacity-0">
            <div v-if="toast"
                class="fixed bottom-6 right-6 z-50 flex items-center gap-3 px-5 py-3.5 rounded-xl shadow-xl text-sm font-medium"
                :class="toast.type === 'success' ? 'bg-emerald-600 text-white' : 'bg-red-600 text-white'">
                <CheckCircle v-if="toast.type === 'success'" class="w-5 h-5 shrink-0" />
                <AlertTriangle v-else class="w-5 h-5 shrink-0" />
                {{ toast.message }}
            </div>
        </Transition>

        <ConfirmationModal :show="showDeleteModal" :title="$t('Are you sure you want to delete this import?')"
            :message="$t('This action cannot be undone and the import session will be moved to the trash.')"
            :confirm-text="$t('Delete Import')" :cancel-text="$t('Cancel')" @close="showDeleteModal = false"
            @confirm="deleteSession" />

        <ConfirmationModal :show="showLeaveConfirm"
            :title="$t('You have unsaved changes')"
            :message="$t('If you leave now, the changes you made to this import will be lost. Do you want to continue?')"
            :confirm-text="$t('Leave without saving')"
            :cancel-text="$t('Stay on this page')"
            @close="cancelLeave"
            @confirm="confirmLeave" />
    </AuthenticatedLayout>
</template>
