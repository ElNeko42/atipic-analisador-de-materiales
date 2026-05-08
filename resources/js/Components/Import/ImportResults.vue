<script setup>
import { ref, computed, provide, nextTick, watch, onMounted } from 'vue';
import { useImportResults } from '@/Composables/useImportResults';
import { useProviderMerge } from '@/Composables/useProviderMerge';
import { useMaterialActions } from '@/Composables/useMaterialActions';
import { useImportValidation } from '@/Composables/useImportValidation';
import { useImportFilter } from '@/Composables/useImportFilter';
import { useScrollBehavior } from '@/Composables/useScrollBehavior';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import ReanalyzeConfirmModal from './ReanalyzeConfirmModal.vue';
import ResultCardHeader from './ResultCardHeader.vue';
import ProviderCard from './ProviderCard.vue';
import MaterialSection from './MaterialSection.vue';
import { AlertTriangle, ArrowUp, Package, Plus, X } from 'lucide-vue-next';

const props = defineProps({
    results: { type: Array, default: () => [] },
    sessionId: { type: String, required: true },
    isSaving: { type: Boolean, default: false },
    serverError: { type: String, default: null },
    searchFilter: { type: String, default: '' },
});

const emit = defineEmits(['save', 'clear-error', 'clear-filter', 'update:dirty', 'reanalyze', 'remove-result']);

const reanalyzeTarget = ref(null);
const showReanalyzeModal = ref(false);

const {
    editableResults,
    deleteTarget,
    showDeleteModal,
    resultDeleteTarget,
    showResultDeleteModal,
    registeredMaterials,
    newMaterials,
    toggleExpanded,
    addProviderMaterial,
    confirmRemoveMaterial,
    executeRemoveMaterial,
    confirmRemoveResult,
    executeRemoveResult,
    totalMaterials,
    totalMatched,
    totalNew,
    fileExtension,
    previewUrl,
    openPreview,
} = useImportResults(props);

const {
    showProviderMergeMenu,
    isPrimaryProvider,
    getMasterName,
    otherProviders,
    mergeWithProvider,
    unmergeProvider,
    toggleMergeMenu,
    getProviderSearchState,
    onProviderSearchInput,
    selectDbProvider,
} = useProviderMerge(editableResults);

const {
    getSearchState, onSearchInput, selectMaterial, closeDropdown,
    isEditingMatch, startEditMatch, cancelEditMatch,
    selectMatchFromSuggestions, setAsNewMaterial, revertToMatch, clearLink,
} = useMaterialActions(editableResults);

const {
    errors,
    hasError,
    fieldClass,
    clearError,
    validate,
    applyServerErrors,
} = useImportValidation(editableResults, isPrimaryProvider);

const searchFilterRef = computed(() => props.searchFilter);
const {
    activeFilter,
    filteredResults,
    filteredRegisteredMaterials,
    filteredNewMaterials,
    filteredTotal,
} = useImportFilter(editableResults, searchFilterRef);

const {
    showScrollTop,
    rootEl,
    scrollToTop,
    scrollToSection,
} = useScrollBehavior();

provide('importValidation', { hasError, fieldClass, clearError });
provide('importActions', {
    getSearchState, onSearchInput, selectMaterial, closeDropdown,
    isEditingMatch, startEditMatch, cancelEditMatch,
    selectMatchFromSuggestions, setAsNewMaterial, revertToMatch, clearLink,
});

const buildSnapshot = (results) => {
    try {
        return JSON.stringify((results || []).map(r => ({
            provider: r.extracted_provider ?? null,
            materials: (r.materials || []).map(m => ({
                action: m.action ?? null,
                selected_match: m.selected_match ?? null,
                proposed_name: m.proposed_name ?? null,
                name: m.name ?? null,
                model: m.model ?? null,
                provider_description: m.provider_description ?? null,
                material_description: m.material_description ?? null,
                reference: m.reference ?? null,
                color: m.color ?? null,
                dimensions: m.dimensions ?? null,
                unit: m.unit ?? null,
                quantity: m.quantity ?? null,
                price: m.price ?? null,
                total_price: m.total_price ?? null,
                discount: m.discount ?? null,
            })),
        })));
    } catch {
        return '';
    }
};

let pristineSnapshot = '';
let snapshotInitialized = false;

const markPristine = () => {
    pristineSnapshot = buildSnapshot(editableResults.value);
    snapshotInitialized = true;
    emit('update:dirty', false);
};

onMounted(() => {
    markPristine();
});

watch(() => props.results, () => {
    nextTick(() => markPristine());
}, { deep: false });

watch(editableResults, (val) => {
    if (!snapshotInitialized) return;
    const current = buildSnapshot(val);
    emit('update:dirty', current !== pristineSnapshot);
}, { deep: true });

// Sube por el DOM desde `el` buscando el primer contenedor con scroll real.
// Buscar el ancestro scrollable más cercano sin salir hacia el body/html.
// No comprobamos scrollHeight > clientHeight a propósito: si el elemento es
// `overflow-y: auto|scroll`, ya es el scroller correcto aunque ahora mismo no
// tenga overflow. Así evitamos caer al fallback scrollIntoView, que propaga
// el scroll hacia el viewport y oculta el header de Import.vue.
const findScrollContainer = (el) => {
    while (el && el !== document.documentElement && el !== document.body) {
        const { overflowY } = getComputedStyle(el);
        if (overflowY === 'auto' || overflowY === 'scroll') {
            return el;
        }
        el = el.parentElement;
    }
    return null;
};

const focusFirstError = async (errorKeys) => {
    if (!errorKeys?.length) return;

    const rIndicesWithError = new Set();
    errorKeys.forEach(key => {
        const m = String(key).match(/^r(\d+)\./);
        if (m) rIndicesWithError.add(parseInt(m[1], 10));
    });
    rIndicesWithError.forEach(rIdx => {
        const r = editableResults.value[rIdx];
        if (r && !r.expanded) r.expanded = true;
    });

    await nextTick();

    const errorSet = new Set(errorKeys);
    const findTarget = () => {
        const nodes = rootEl.value?.querySelectorAll('[data-field]') || [];
        for (const el of nodes) {
            if (errorSet.has(el.dataset.field)) return el;
        }
        return null;
    };

    let target = findTarget();
    if (!target && props.searchFilter) {
        emit('clear-filter');
        await nextTick();
        target = findTarget();
    }
    if (!target) return;

    const focusable = target.matches('input, select, textarea')
        ? target
        : target.querySelector('input, select, textarea');

    // Buscar el contenedor scrollable partiendo desde rootEl (el wrapper de este
    // componente), no desde el target, para asegurarnos de encontrar el div
    // overflow-y-auto de Import.vue y nunca tocar contenedores superiores.
    const container = findScrollContainer(rootEl.value?.parentElement ?? null);
    if (container) {
        const containerRect = container.getBoundingClientRect();
        const targetRect    = target.getBoundingClientRect();
        const relativeTop   = targetRect.top - containerRect.top + container.scrollTop;
        const centerOffset  = relativeTop - container.clientHeight / 2 + targetRect.height / 2;
        container.scrollTo({ top: Math.max(0, centerOffset), behavior: 'smooth' });
    }
    // Si no se encuentra contenedor scrollable, NO hacemos scrollIntoView:
    // ese método propaga el scroll hacia los ancestros y puede desplazar el
    // <body>, ocultando el header de Import.vue. Preferimos no scrollear.

    if (focusable) {
        setTimeout(() => focusable.focus({ preventScroll: true }), 350);
    }
};

const handleSave = async () => {
    if (props.isSaving) return;
    emit('clear-error');
    if (!validate()) {
        await focusFirstError(Object.keys(errors.value));
        return;
    }
    emit('save', editableResults.value);
};

const handleApplyServerErrors = async (serverErrors) => {
    applyServerErrors(serverErrors);
    await nextTick();
    await focusFirstError(Object.keys(errors.value));
};

const triggerSave = () => handleSave();
const getResults = () => editableResults.value;

const openReanalyzeModal = (rIdx) => {
    const result = editableResults.value[rIdx];
    reanalyzeTarget.value = {
        rIdx,
        fileIndex: result._file_index,
        fileName: result.metadata?.fileName || '',
    };
    showReanalyzeModal.value = true;
};

const confirmReanalyze = () => {
    if (!reanalyzeTarget.value) return;
    const { fileIndex } = reanalyzeTarget.value;
    showReanalyzeModal.value = false;
    reanalyzeTarget.value = null;
    emit('reanalyze', fileIndex);
};

defineExpose({ triggerSave, getResults, applyServerErrors: handleApplyServerErrors, markPristine });
</script>

<template>
    <div ref="rootEl" class="space-y-6 relative" @click="showProviderMergeMenu = {}">

        <Transition enter-active-class="transition ease-out duration-200" enter-from-class="opacity-0 translate-y-2"
            enter-to-class="opacity-100 translate-y-0" leave-active-class="transition ease-in duration-150"
            leave-from-class="opacity-100 translate-y-0" leave-to-class="opacity-0 translate-y-2">
            <button v-if="showScrollTop" @click="scrollToTop"
                class="fixed bottom-6 right-6 z-50 flex h-10 w-10 items-center justify-center rounded-full bg-indigo-600 text-white shadow-lg shadow-indigo-500/30 hover:bg-indigo-700 transition-all active:scale-95 cursor-pointer"
                :title="$t('Scroll to top')">
                <ArrowUp class="w-5 h-5" />
            </button>
        </Transition>

        <div v-if="serverError"
            class="flex items-start gap-3 px-4 py-3 rounded-xl bg-red-100/70 dark:bg-red-950/20 border border-red-300 dark:border-red-800/30">
            <AlertTriangle class="w-5 h-5 text-red-500 shrink-0 mt-0.5" />
            <div class="flex-1 min-w-0">
                <p class="text-sm font-medium text-red-700 dark:text-red-300">{{ $t('Error saving import') }}</p>
                <p class="text-xs text-red-600 dark:text-red-400 mt-1 whitespace-pre-line">{{ serverError }}</p>
            </div>
            <button @click="emit('clear-error')"
                class="shrink-0 p-1 rounded text-red-400 hover:text-red-600 transition-colors cursor-pointer">
                <X class="w-4 h-4" />
            </button>
        </div>

        <div v-if="Object.keys(errors).length > 0"
            class="flex items-center gap-2 px-4 py-2.5 rounded-xl bg-red-100/70 dark:bg-red-950/20 border border-red-300 dark:border-red-800/30">
            <AlertTriangle class="w-4 h-4 text-red-500 shrink-0" />
            <p class="text-xs text-red-600 dark:text-red-400">
                {{ $t('Please fill in all required fields marked with') }} <span class="font-bold">*</span>
            </p>
        </div>

        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100">{{ $t('Review Import Results') }}</h2>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
                    <template v-if="activeFilter">
                        {{ filteredTotal }} / {{ totalMaterials }} {{ $t('materials') }}
                    </template>
                    <template v-else>
                        {{ totalMaterials }} {{ $t('materials') }} ·
                        <span class="text-emerald-600 dark:text-emerald-400">{{ totalMatched }} {{ $t('matched') }}</span> ·
                        <span class="text-amber-600 dark:text-amber-400">{{ totalNew }} {{ $t('new') }}</span>
                    </template>
                </p>
            </div>
        </div>

        <div v-for="{ result, rIdx } in filteredResults" :key="rIdx"
            class="rounded-2xl border border-slate-200 dark:border-white/10 bg-white dark:bg-white/[0.02] overflow-hidden shadow-sm dark:shadow-none">

            <ResultCardHeader
                :result="result"
                :rIdx="rIdx"
                :registered-count="registeredMaterials(result).length"
                :new-count="newMaterials(result).length"
                :file-ext="fileExtension(result.metadata?.fileName)"
                :has-preview="!!previewUrl(result)"
                @toggle="toggleExpanded(rIdx)"
                @scroll-to="scrollToSection(rIdx, $event)"
                @open-preview="openPreview($event, result)"
                @remove="confirmRemoveResult(rIdx)"
                @reanalyze="openReanalyzeModal(rIdx)"
            />

            <div v-if="result.expanded">
                <ProviderCard
                    :result="result"
                    :rIdx="rIdx"
                    :is-primary="isPrimaryProvider(rIdx)"
                    :master-name="getMasterName(rIdx)"
                    :other-providers="otherProviders(rIdx)"
                    :show-merge-menu="!!showProviderMergeMenu[rIdx]"
                    :provider-search-state="getProviderSearchState(rIdx)"
                    :total-results="editableResults.length"
                    @unmerge="unmergeProvider(rIdx)"
                    @toggle-merge-menu="toggleMergeMenu(rIdx)"
                    @merge-with="mergeWithProvider(rIdx, $event)"
                    @provider-search-input="onProviderSearchInput(rIdx)"
                    @select-db-provider="selectDbProvider(rIdx, $event)"
                />

                <MaterialSection
                    v-if="registeredMaterials(result).length"
                    :rIdx="rIdx"
                    :all-materials="result.materials"
                    :filtered-materials="filteredRegisteredMaterials(result)"
                    :total-count="registeredMaterials(result).length"
                    :active-filter="activeFilter"
                    variant="registered"
                    :section-id="`section-${rIdx}-registered`"
                    @add-material="addProviderMaterial"
                    @remove-material="confirmRemoveMaterial"
                />

                <MaterialSection
                    v-if="newMaterials(result).length"
                    :rIdx="rIdx"
                    :all-materials="result.materials"
                    :filtered-materials="filteredNewMaterials(result)"
                    :total-count="newMaterials(result).length"
                    :active-filter="activeFilter"
                    variant="new"
                    :section-id="`section-${rIdx}-new`"
                    @add-material="addProviderMaterial"
                    @remove-material="confirmRemoveMaterial"
                />

                <div v-if="!newMaterials(result).length" class="border-t border-slate-200 dark:border-white/5">
                    <div class="px-4 sm:px-6 py-3">
                        <button @click="addProviderMaterial(rIdx)"
                            class="flex items-center gap-2 px-4 py-2 rounded-xl border border-dashed border-slate-300 dark:border-white/15 text-xs text-slate-500 dark:text-slate-400 hover:text-indigo-500 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-500/40 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20 transition-colors cursor-pointer">
                            <Plus class="w-3.5 h-3.5" />
                            {{ $t('Add material manually') }}
                        </button>
                    </div>
                </div>

                <div v-if="!result.materials.length"
                    class="px-4 sm:px-6 py-8 text-center border-t border-slate-200 dark:border-white/5">
                    <Package class="w-8 h-8 text-slate-400 dark:text-slate-600 mx-auto mb-2" />
                    <p class="text-sm text-slate-400 mb-3">{{ $t('No materials were extracted from this document.') }}</p>
                    <button @click="addProviderMaterial(rIdx)"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-dashed border-slate-300 dark:border-white/15 text-xs text-slate-500 dark:text-slate-400 hover:text-indigo-500 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-500/40 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20 transition-colors cursor-pointer">
                        <Plus class="w-3.5 h-3.5" />
                        {{ $t('Add material manually') }}
                    </button>
                </div>
            </div>
        </div>

        <ConfirmationModal
            :show="showDeleteModal"
            :title="$t('Are you sure you want to delete this material?')"
            :message="$t('This material will be removed from the import results.')"
            :confirm-text="$t('Delete')"
            :cancel-text="$t('Cancel')"
            @close="showDeleteModal = false"
            @confirm="executeRemoveMaterial"
        />

        <ReanalyzeConfirmModal
            :show="showReanalyzeModal"
            :file-name="reanalyzeTarget?.fileName || ''"
            @close="showReanalyzeModal = false; reanalyzeTarget = null"
            @confirm="confirmReanalyze"
        />

        <ConfirmationModal
            :show="showResultDeleteModal"
            :title="$t('Remove document from import?')"
            :message="$t('This document and all its materials will be removed from the current review. This does not delete the original file.')"
            :confirm-text="$t('Remove')"
            :cancel-text="$t('Cancel')"
            @close="showResultDeleteModal = false"
            @confirm="() => { const fi = executeRemoveResult(); if (fi !== null) emit('remove-result', fi); }"
        />
    </div>
</template>
