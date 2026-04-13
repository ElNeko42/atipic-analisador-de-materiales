<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import axios from 'axios';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import {
    CheckCircle, AlertTriangle, Building2, FileText, ChevronDown, ChevronUp,
    Search, X, Package, Plus, Trash2, Link2, Loader2, UserPen, ExternalLink,
    Pencil, ArrowUp, Unlink, GitMerge,
} from 'lucide-vue-next';

const props = defineProps({
    results: { type: Array, default: () => [] },
    sessionId: { type: String, required: true },
    isSaving: { type: Boolean, default: false },
    serverError: { type: String, default: null },
    searchFilter: { type: String, default: '' },
});

const emit = defineEmits(['save', 'clear-error']);

const editableResults = ref(
    (() => {
        const items = props.results.map((r, i) => ({
            ...r,
            expanded: true,
            extracted_provider: { ...r.extracted_provider },
            _originalProvider: { ...r.extracted_provider },
            _providerGroupId: r.related_provider_idx ?? i,
            materials: r.materials.map(m => ({
                ...m,
                original_match: !!m.has_match,
                action: m.has_match ? 'link' : 'create',
                selected_match: m.catalog_matches?.[0]?.id || null,
                selected_match_name: m.catalog_matches?.[0]?.name || null,
                proposed_name: m.proposed_name || m.name || '',
                provider_description: m.provider_description || m.description || '',
                material_description: m.material_description || '',
                keywords: Array.isArray(m.keywords) ? [...m.keywords] : (m.keyword ? [m.keyword] : []),
            })),
        }));

        items.forEach((item, i) => {
            const masterIdx = item._providerGroupId;
            if (masterIdx !== i && items[masterIdx]) {
                item.extracted_provider = items[masterIdx].extracted_provider;
            }
        });

        return items;
    })()
);

const providerLinks = ref({});
const showProviderMergeMenu = ref({});

const isPrimaryProvider = (rIdx) => {
    if (providerLinks.value[rIdx] !== undefined) return false;
    const r = editableResults.value[rIdx];
    return r._providerGroupId === rIdx;
};

const getMasterRIdx = (rIdx) => {
    if (providerLinks.value[rIdx] !== undefined) return providerLinks.value[rIdx];
    const r = editableResults.value[rIdx];
    if (r._providerGroupId !== rIdx) return r._providerGroupId;
    return null;
};

const getMasterName = (rIdx) => {
    const masterIdx = getMasterRIdx(rIdx);
    if (masterIdx === null) return null;
    return editableResults.value[masterIdx]?.extracted_provider?.name || `File ${masterIdx + 1}`;
};

const otherProviders = (rIdx) =>
    editableResults.value
        .map((r, i) => ({ rIdx: i, name: r.extracted_provider?.name, fileName: r.metadata?.fileName }))
        .filter(({ rIdx: i }) => i !== rIdx && isPrimaryProvider(i));

const mergeWithProvider = (secondaryRIdx, masterRIdx) => {
    providerLinks.value = { ...providerLinks.value, [secondaryRIdx]: masterRIdx };
    editableResults.value[secondaryRIdx].extracted_provider =
        editableResults.value[masterRIdx].extracted_provider;
    showProviderMergeMenu.value = { ...showProviderMergeMenu.value, [secondaryRIdx]: false };
};

const providerSearchStates = ref({});

const getProviderSearchState = (rIdx) => {
    if (!providerSearchStates.value[rIdx]) {
        providerSearchStates.value[rIdx] = {
            query: '',
            results: [],
            isSearching: false,
            searched: false,
            debounceTimer: null,
        };
    }
    return providerSearchStates.value[rIdx];
};

const searchDbProvidersQuery = async (rIdx) => {
    const state = getProviderSearchState(rIdx);
    const query = state.query.trim();

    if (query.length < 2) {
        state.results = [];
        state.searched = false;
        return;
    }

    state.isSearching = true;

    try {
        const { data } = await axios.get(route('import.search-providers'), {
            params: { q: query, limit: 10 },
        });
        state.results = data.providers ?? [];
        state.searched = true;
    } catch (e) {
        state.results = [];
        state.searched = true;
    } finally {
        state.isSearching = false;
    }
};

const onProviderSearchInput = (rIdx) => {
    const state = getProviderSearchState(rIdx);
    if (state.debounceTimer) clearTimeout(state.debounceTimer);
    state.debounceTimer = setTimeout(() => searchDbProvidersQuery(rIdx), 300);
};

const selectDbProvider = (rIdx, dbProvider) => {
    const result = editableResults.value[rIdx];
    result.extracted_provider = {
        ...result.extracted_provider,
        name: dbProvider.name ?? '',
        nif: dbProvider.nif ?? '',
        email: dbProvider.email ?? '',
        phone: dbProvider.phone ?? '',
        address: dbProvider.address ?? '',
        website: dbProvider.website ?? '',
        contact: dbProvider.notes ?? '',
    };
    result.existing_provider_id = dbProvider.id;

    const state = getProviderSearchState(rIdx);
    state.query = '';
    state.results = [];
    state.searched = false;

    showProviderMergeMenu.value = { ...showProviderMergeMenu.value, [rIdx]: false };
};

const unmergeProvider = (rIdx) => {
    const original = editableResults.value[rIdx]._originalProvider;
    editableResults.value[rIdx].extracted_provider = { ...original };
    editableResults.value[rIdx]._providerGroupId = rIdx;
    const links = { ...providerLinks.value };
    delete links[rIdx];
    providerLinks.value = links;
};

const toggleMergeMenu = (rIdx) => {
    showProviderMergeMenu.value = {
        ...showProviderMergeMenu.value,
        [rIdx]: !showProviderMergeMenu.value[rIdx],
    };
};

const registeredMaterials = (result) =>
    result.materials.filter(m => m.original_match);

const newMaterials = (result) =>
    result.materials.filter(m => !m.original_match);

const toggleExpanded = (idx) => {
    editableResults.value[idx].expanded = !editableResults.value[idx].expanded;
};

const globalIdx = (rIdx, mat) => {
    return editableResults.value[rIdx].materials.indexOf(mat);
};

const relinkMaterial = (rIdx, mIdx, matchId, matchName) => {
    const mat = editableResults.value[rIdx].materials[mIdx];
    mat.has_match = true;
    mat.action = 'link';
    mat.selected_match = matchId;
    mat.selected_match_name = matchName;
};

const addProviderMaterial = (rIdx) => {
    const materials = editableResults.value[rIdx].materials;
    const maxIndex = materials.length > 0
        ? Math.max(...materials.map(m => m.index ?? 0))
        : 0;

    materials.push({
        index: maxIndex + 1,
        reference: '',
        name: '',
        model: '',
        provider_description: '',
        material_description: '',
        color: '',
        dimensions: '',
        keyword: '',
        keywords: [],
        proposed_name: '',
        price: 0,
        unit: 'ud',
        quantity: 1,
        discount: 0,
        catalog_matches: [],
        has_match: false,
        original_match: false,
        action: 'create',
        selected_match: null,
        selected_match_name: null,
        manual: true,
    });
};

const deleteTarget = ref(null);
const showDeleteModal = ref(false);

const confirmRemoveMaterial = (rIdx, mIdx) => {
    deleteTarget.value = { rIdx, mIdx };
    showDeleteModal.value = true;
};

const executeRemoveMaterial = () => {
    if (deleteTarget.value) {
        const { rIdx, mIdx } = deleteTarget.value;
        editableResults.value[rIdx].materials.splice(mIdx, 1);
    }
    showDeleteModal.value = false;
    deleteTarget.value = null;
};

const handleSave = () => {
    if (props.isSaving) return;
    emit('clear-error');
    if (!validate()) return;
    emit('save', editableResults.value);
};

const triggerSave = () => handleSave();

const applyServerErrors = (laravelErrors) => {
    const mapped = {};

    Object.keys(laravelErrors || {}).forEach(key => {
        let m;

        m = key.match(/^results\.(\d+)\.proveedor_extraido/);
        if (m) { mapped[`r${m[1]}.prov.name`] = 'Required'; return; }

        m = key.match(/^results\.(\d+)\.productos\.(\d+)\.nombre/);
        if (m) { mapped[`r${m[1]}.m${m[2]}.name`] = 'Required'; return; }

        m = key.match(/^results\.(\d+)\.productos\.(\d+)\.nombre_propuesto/);
        if (m) { mapped[`r${m[1]}.m${m[2]}.proposed_name`] = 'Required'; return; }

        m = key.match(/^results\.(\d+)\.productos\.(\d+)\.(match|selected_match)/);
        if (m) { mapped[`r${m[1]}.m${m[2]}.match`] = 'Required'; return; }
    });

    errors.value = { ...errors.value, ...mapped };

    const firstKey = Object.keys(mapped)[0];
    if (firstKey) {
        const el = document.querySelector(`[data-field="${firstKey}"]`);
        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
};

defineExpose({ triggerSave, applyServerErrors });

const activeFilter = computed(() => props.searchFilter?.trim() || '');

const normalize = (str) =>
    (str || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

const matchesFilter = (mat, result) => {
    if (!activeFilter.value) return true;
    const q = normalize(activeFilter.value);
    const inMaterial = normalize(mat.name).includes(q)
        || normalize(mat.proposed_name).includes(q)
        || normalize(mat.provider_description).includes(q);
    const inProvider = normalize(result?.extracted_provider?.name).includes(q);
    return inMaterial || inProvider;
};

const filteredRegisteredMaterials = (result) =>
    registeredMaterials(result).filter(m => matchesFilter(m, result));

const filteredNewMaterials = (result) =>
    newMaterials(result).filter(m => matchesFilter(m, result));

const filteredTotal = computed(() =>
    editableResults.value.reduce(
        (sum, r) => sum + r.materials.filter(m => matchesFilter(m, r)).length,
        0
    )
);

const filteredResults = computed(() => {
    if (!activeFilter.value) return editableResults.value.map((r, i) => ({ result: r, rIdx: i }));
    return editableResults.value
        .map((r, i) => ({ result: r, rIdx: i }))
        .filter(({ result: r }) => {
            const providerMatch = normalize(r.extracted_provider?.name).includes(normalize(activeFilter.value));
            const anyMaterial = r.materials.some(m => matchesFilter(m, r));
            return providerMatch || anyMaterial;
        });
});

const matchEditMode = ref({});
const matchEditOriginal = ref({});

const isEditingMatch = (rIdx, mIdx) => !!matchEditMode.value[`${rIdx}_${mIdx}`];

const startEditMatch = (rIdx, mIdx) => {
    const key = `${rIdx}_${mIdx}`;
    const mat = editableResults.value[rIdx].materials[mIdx];
    matchEditOriginal.value[key] = {
        selected_match: mat.selected_match,
        selected_match_name: mat.selected_match_name,
    };
    matchEditMode.value[key] = true;
    const state = getSearchState(rIdx, mIdx);
    state.query = '';
    state.results = [];
    state.showDropdown = false;
};

const cancelEditMatch = (rIdx, mIdx) => {
    const key = `${rIdx}_${mIdx}`;
    const original = matchEditOriginal.value[key];
    if (original) {
        const mat = editableResults.value[rIdx].materials[mIdx];
        mat.selected_match = original.selected_match;
        mat.selected_match_name = original.selected_match_name;
        mat.has_match = true;
        mat.action = 'link';
    }
    matchEditMode.value[key] = false;
    const state = getSearchState(rIdx, mIdx);
    state.showDropdown = false;
    state.query = '';
    state.results = [];
};

const selectMatchFromSuggestions = (rIdx, mIdx, match) => {
    relinkMaterial(rIdx, mIdx, match.id, match.name + (match.model ? ` (${match.model})` : ''));
    matchEditMode.value[`${rIdx}_${mIdx}`] = false;
    const state = getSearchState(rIdx, mIdx);
    state.showDropdown = false;
    state.query = '';
    state.results = [];
};

const setAsNewMaterial = (rIdx, mIdx) => {
    const mat = editableResults.value[rIdx].materials[mIdx];
    mat.action = 'create';
    mat.selected_match = null;
    mat.selected_match_name = null;
    mat.has_match = false;
    matchEditMode.value[`${rIdx}_${mIdx}`] = false;
};

const revertToMatch = (rIdx, mIdx) => {
    const mat = editableResults.value[rIdx].materials[mIdx];
    mat.action = 'link';
    mat.has_match = true;
    if (mat.catalog_matches?.length) {
        mat.selected_match = mat.catalog_matches[0].id;
        mat.selected_match_name = mat.catalog_matches[0].name + (mat.catalog_matches[0].model ? ` (${mat.catalog_matches[0].model})` : '');
    }
};

const scrollToSection = (rIdx, type) => {
    const el = document.getElementById(`section-${rIdx}-${type}`);
    if (el && scrollContainer.value) {
        const containerTop = scrollContainer.value.getBoundingClientRect().top;
        const elTop = el.getBoundingClientRect().top;
        const offset = elTop - containerTop + scrollContainer.value.scrollTop;
        scrollContainer.value.scrollTo({ top: offset, behavior: 'smooth' });
    }
};

const errors = ref({});

const hasError = (key) => !!errors.value[key];

const fieldClass = (key, base) => {
    if (!hasError(key)) return base;
    return base + ' !border-red-400 dark:!border-red-500 !ring-red-400/20';
};

const clearError = (key) => {
    if (errors.value[key]) {
        delete errors.value[key];
        errors.value = { ...errors.value };
    }
};

const validate = () => {
    const errs = {};

    editableResults.value.forEach((result, rIdx) => {
        if (isPrimaryProvider(rIdx) && !result.extracted_provider?.name?.trim()) {
            errs[`r${rIdx}.prov.name`] = 'Required';
        }

        result.materials.forEach((mat, mIdx) => {
            const key = `r${rIdx}.m${mIdx}`;

            if (!mat.name?.trim()) {
                errs[`${key}.name`] = 'Required';
            }

            const action = mat.action;

            if ((action === 'link' || action === 'search') && !mat.selected_match) {
                errs[`${key}.match`] = 'Select a material';
            }

            if (action === 'create' && !mat.selected_match) {
                const hasName = mat.proposed_name?.trim() || mat.name?.trim() || mat.provider_description?.trim();
                if (!hasName) {
                    errs[`${key}.proposed_name`] = 'Required';
                }
            }
        });
    });

    errors.value = errs;

    if (Object.keys(errs).length > 0) {
        const firstKey = Object.keys(errs)[0];
        const el = document.querySelector(`[data-field="${firstKey}"]`);
        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    return Object.keys(errs).length === 0;
};

const totalMaterials = computed(() =>
    editableResults.value.reduce((sum, r) => sum + r.materials.length, 0)
);

const totalMatched = computed(() =>
    editableResults.value.reduce((sum, r) => sum + registeredMaterials(r).length, 0)
);

const totalNew = computed(() =>
    editableResults.value.reduce((sum, r) => sum + newMaterials(r).length, 0)
);

const fileExtension = (name) => {
    if (!name) return '';
    return name.split('.').pop()?.toLowerCase() || '';
};

const previewUrl = (result) => {
    const fileIndex = result._file_index;
    if (!fileIndex || !result._stored_path) return null;
    return route('import.preview-file', [props.sessionId, fileIndex]);
};

const openPreview = (e, result) => {
    e.stopPropagation();
    const url = previewUrl(result);
    if (url) window.open(url, '_blank');
};

const searchStates = ref({});

const getSearchState = (rIdx, mIdx) => {
    const key = `${rIdx}_${mIdx}`;
    if (!searchStates.value[key]) {
        searchStates.value[key] = {
            query: '',
            results: [],
            isSearching: false,
            showDropdown: false,
            debounceTimer: null,
        };
    }
    return searchStates.value[key];
};

const searchMaterialsQuery = async (rIdx, mIdx) => {
    const state = getSearchState(rIdx, mIdx);
    const query = state.query.trim();

    if (query.length < 2) {
        state.results = [];
        state.showDropdown = false;
        return;
    }

    state.isSearching = true;

    try {
        const { data } = await axios.get(route('import.search-materials'), {
            params: { q: query, limit: 10 },
        });
        state.results = data.materials ?? [];
        state.showDropdown = true;
    } catch (e) {
        state.results = [];
        state.showDropdown = true;
    } finally {
        state.isSearching = false;
    }
};

const onSearchInput = (rIdx, mIdx) => {
    const state = getSearchState(rIdx, mIdx);
    if (state.debounceTimer) clearTimeout(state.debounceTimer);
    state.debounceTimer = setTimeout(() => searchMaterialsQuery(rIdx, mIdx), 300);
};

const selectMaterial = (rIdx, mIdx, material) => {
    const mat = editableResults.value[rIdx].materials[mIdx];
    mat.selected_match = material.id;
    mat.selected_match_name = material.name + (material.model ? ` (${material.model})` : '');
    mat.has_match = true;
    mat.action = 'link';

    if (!mat.catalog_matches) mat.catalog_matches = [];
    if (!mat.catalog_matches.some(m => m.id === material.id)) {
        mat.catalog_matches.unshift(material);
    }

    const state = getSearchState(rIdx, mIdx);
    state.showDropdown = false;
    state.query = '';
    state.results = [];

    if (matchEditMode.value[`${rIdx}_${mIdx}`]) {
        matchEditMode.value[`${rIdx}_${mIdx}`] = false;
    }
};

const clearLink = (rIdx, mIdx) => {
    const mat = editableResults.value[rIdx].materials[mIdx];
    mat.selected_match = null;
    mat.selected_match_name = null;
    mat.has_match = false;
    mat.action = 'create';

    const state = getSearchState(rIdx, mIdx);
    state.query = '';
    state.results = [];
    state.showDropdown = false;
};

const closeDropdown = (rIdx, mIdx) => {
    setTimeout(() => {
        const state = getSearchState(rIdx, mIdx);
        state.showDropdown = false;
    }, 200);
};

const inputClass = 'w-full min-w-0 h-8 px-2.5 text-sm rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-400/60 outline-none transition-all';
const inputSmClass = 'w-full min-w-0 h-8 px-2 text-sm text-right rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 outline-none transition-all tabular-nums';
const unitOptions = ['ud', 'metro', 'm2', 'm3', 'kg', 'g', 'l', 'ml', 'cm', 'mm', 'rollo', 'caja', 'palet', 'saco', 'bobina', 'bote', 'par','micro', 'pack', 'set', 'otro'];

const showScrollTop = ref(false);
const scrollContainer = ref(null);
const rootEl = ref(null);

const onScroll = () => {
    const el = scrollContainer.value;
    if (el) showScrollTop.value = el.scrollTop > 300;
};

const scrollToTop = () => {
    const el = scrollContainer.value;
    if (el) el.scrollTo({ top: 0, behavior: 'smooth' });
};

onMounted(() => {
    if (rootEl.value) {
        const parent = rootEl.value.closest('.overflow-y-auto') || rootEl.value.parentElement;
        if (parent) {
            scrollContainer.value = parent;
            parent.addEventListener('scroll', onScroll);
        }
    }
});

onBeforeUnmount(() => {
    if (scrollContainer.value) {
        scrollContainer.value.removeEventListener('scroll', onScroll);
    }
});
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
            class="flex items-start gap-3 px-4 py-3 rounded-xl bg-red-50 dark:bg-red-950/20 border border-red-200 dark:border-red-800/30">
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
            class="flex items-center gap-2 px-4 py-2.5 rounded-xl bg-red-50 dark:bg-red-950/20 border border-red-200 dark:border-red-800/30">
            <AlertTriangle class="w-4 h-4 text-red-500 shrink-0" />
            <p class="text-xs text-red-600 dark:text-red-400">
                {{ $t('Please fill in all required fields marked with') }} <span class="font-bold">*</span>
            </p>
        </div>

        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100">
                    {{ $t('Review Import Results') }}
                </h2>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
                    <template v-if="activeFilter">
                        {{ filteredTotal }} / {{ totalMaterials }} {{ $t('materials') }}
                    </template>
                    <template v-else>
                        {{ totalMaterials }} {{ $t('materials') }} ·
                        <span class="text-emerald-600 dark:text-emerald-400">{{ totalMatched }} {{ $t('matched')
                            }}</span> ·
                        <span class="text-amber-600 dark:text-amber-400">{{ totalNew }} {{ $t('new') }}</span>
                    </template>
                </p>
            </div>
        </div>

        <div v-for="{ result, rIdx } in filteredResults" :key="rIdx"
            class="rounded-2xl border border-slate-200 dark:border-white/10 bg-white dark:bg-white/[0.02] overflow-hidden">
            <div @click="toggleExpanded(rIdx)"
                class="flex flex-col sm:flex-row sm:items-center gap-4 px-4 sm:px-6 py-4 cursor-pointer hover:bg-slate-50 dark:hover:bg-white/[0.03] transition-colors">
                <div class="flex items-center gap-3 flex-1 min-w-0">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl" :class="{
                        'bg-red-50 dark:bg-red-950/30': fileExtension(result.metadata?.fileName) === 'pdf',
                        'bg-emerald-50 dark:bg-emerald-950/30': ['xlsx', 'xls', 'csv'].includes(fileExtension(result.metadata?.fileName)),
                        'bg-indigo-50 dark:bg-indigo-950/30': !['pdf', 'xlsx', 'xls', 'csv'].includes(fileExtension(result.metadata?.fileName)),
                    }">
                        <FileText class="w-5 h-5" :class="{
                            'text-red-500': fileExtension(result.metadata?.fileName) === 'pdf',
                            'text-emerald-500': ['xlsx', 'xls', 'csv'].includes(fileExtension(result.metadata?.fileName)),
                            'text-indigo-500': !['pdf', 'xlsx', 'xls', 'csv'].includes(fileExtension(result.metadata?.fileName)),
                        }" />
                    </div>
                    <div class="flex-1 min-w-0">
                        <span class="font-semibold text-slate-800 dark:text-slate-100">
                            {{ result.metadata?.fileName || `${$t('Document')} ${rIdx + 1}` }}
                        </span>
                        <span class="text-slate-500 dark:text-slate-400">
                            - {{ result.materials.length }} {{ $t('materials') }}
                        </span>
                    </div>
                    <button v-if="previewUrl(result)" @click="openPreview($event, result)"
                        class="shrink-0 flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/10 text-slate-500 dark:text-slate-400 text-xs font-medium hover:bg-slate-100 dark:hover:bg-white/10 hover:text-slate-700 dark:hover:text-slate-200 transition-colors cursor-pointer"
                        :title="$t('View document')">
                        <ExternalLink class="w-3.5 h-3.5" />
                        <span class="hidden sm:inline">{{ $t('View') }}</span>
                    </button>
                </div>
                <div class="flex items-center gap-2 pl-12 sm:pl-0">
                    <button v-if="registeredMaterials(result).length" @click.stop="scrollToSection(rIdx, 'registered')"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-400 text-xs font-medium hover:bg-emerald-100 dark:hover:bg-emerald-950/50 transition-colors cursor-pointer">
                        <CheckCircle class="w-3 h-3" />
                        {{ registeredMaterials(result).length }} {{ $t('matched') }}
                    </button>
                    <button v-if="newMaterials(result).length" @click.stop="scrollToSection(rIdx, 'new')"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-950/30 text-amber-700 dark:text-amber-400 text-xs font-medium hover:bg-amber-100 dark:hover:bg-amber-950/50 transition-colors cursor-pointer">
                        <AlertTriangle class="w-3 h-3" />
                        {{ newMaterials(result).length }} {{ $t('new') }}
                    </button>
                    <ChevronUp v-if="result.expanded" class="w-4 h-4 text-slate-400 ml-1" />
                    <ChevronDown v-else class="w-4 h-4 text-slate-400 ml-1" />
                </div>
            </div>

            <div v-if="result.expanded">
                <div
                    class="px-4 sm:px-6 py-4 border-t border-violet-200/60 dark:border-violet-900/40 bg-violet-100/60 dark:bg-violet-950/30">
                    <div class="flex items-center gap-2 mb-3">
                        <Building2 class="w-6 h-6 text-violet-700 dark:text-violet-300" />
                        <span
                            class="text-md font-semibold text-violet-800 dark:text-violet-200 uppercase tracking-wider flex-1 min-w-0 truncate">
                            {{ $t('Supplier') }} : {{ result.extracted_provider.name }}
                        </span>
                        <span v-if="result.existing_provider_id"
                            class="shrink-0 inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400"
                            :title="$t('Supplier already registered')">
                            <CheckCircle class="w-3 h-3" />
                            {{ $t('Registered') }}
                        </span>

                        <!-- Secondary: linked chip + unlink button -->
                        <template v-if="!isPrimaryProvider(rIdx)">
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span
                                    class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg bg-indigo-100 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 text-[11px] font-medium">
                                    <Link2 class="w-3 h-3" />
                                    {{ $t('Linked to') }} {{ getMasterName(rIdx) }}
                                </span>
                                <button @click.stop="unmergeProvider(rIdx)"
                                    class="flex items-center gap-1 px-2 py-1 rounded-lg text-[11px] text-slate-500 dark:text-slate-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 border border-slate-200 dark:border-white/10 transition-colors cursor-pointer"
                                    :title="$t('Unlink provider')">
                                    <Unlink class="w-3 h-3" />
                                    {{ $t('Unlink') }}
                                </button>
                            </div>
                        </template>

                        <!-- Primary: merge button (only if there are other providers) -->
                        <template v-else-if="editableResults.length > 1">
                            <div class="relative shrink-0">
                                <button @click.stop="toggleMergeMenu(rIdx)"
                                    class="flex items-center gap-1.5 px-2 py-1 rounded-lg text-[11px] text-slate-500 dark:text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-950/30 border border-slate-200 dark:border-white/10 transition-colors cursor-pointer"
                                    :title="$t('Link to another provider')">
                                    <GitMerge class="w-3.5 h-3.5" />
                                    {{ $t('Same as...') }}
                                </button>
                                <div v-if="showProviderMergeMenu[rIdx]" @click.stop
                                    class="absolute right-0 top-full mt-1 z-50 w-[320px] rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-800 shadow-xl shadow-slate-200/50 dark:shadow-black/30 overflow-hidden">
                                    <div v-if="otherProviders(rIdx).length">
                                        <div class="px-3 py-2 border-b border-slate-100 dark:border-white/5">
                                            <p
                                                class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                                {{ $t('From this import') }}</p>
                                        </div>
                                        <div class="max-h-40 overflow-y-auto">
                                            <button v-for="op in otherProviders(rIdx)" :key="op.rIdx"
                                                @mousedown.prevent="mergeWithProvider(rIdx, op.rIdx)"
                                                class="w-full text-left px-3 py-2.5 hover:bg-indigo-50 dark:hover:bg-indigo-950/20 transition-colors border-b border-slate-100 dark:border-white/5 last:border-0 cursor-pointer">
                                                <p
                                                    class="text-xs font-medium text-slate-700 dark:text-slate-200 truncate">
                                                    {{ op.name || $t('Unknown') }}</p>
                                                <p class="text-[11px] text-slate-400 dark:text-slate-500 truncate">{{
                                                    op.fileName }}</p>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="px-3 py-2 border-b border-t border-slate-100 dark:border-white/5 bg-slate-50/50 dark:bg-white/[0.02]">
                                        <p
                                            class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">
                                            {{ $t('Search in database') }}</p>
                                        <div class="relative">
                                            <Search
                                                class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-400 pointer-events-none" />
                                            <input type="text"
                                                v-model="getProviderSearchState(rIdx).query"
                                                @input="onProviderSearchInput(rIdx)"
                                                @click.stop
                                                :placeholder="$t('Search by name, NIF or email...')"
                                                class="w-full min-w-0 h-8 pl-8 pr-8 text-xs rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-indigo-400/30 focus:border-indigo-400 outline-none transition-all" />
                                            <Loader2 v-if="getProviderSearchState(rIdx).isSearching"
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-indigo-400 animate-spin" />
                                        </div>
                                    </div>
                                    <div v-if="getProviderSearchState(rIdx).results.length"
                                        class="max-h-48 overflow-y-auto">
                                        <button
                                            v-for="dbp in getProviderSearchState(rIdx).results"
                                            :key="dbp.id"
                                            @mousedown.prevent="selectDbProvider(rIdx, dbp)"
                                            class="w-full text-left px-3 py-2.5 flex items-start gap-2.5 hover:bg-emerald-50 dark:hover:bg-emerald-950/20 transition-colors border-b border-slate-100 dark:border-white/5 last:border-0 cursor-pointer">
                                            <Building2 class="w-4 h-4 text-emerald-500 shrink-0 mt-0.5" />
                                            <div class="min-w-0 flex-1">
                                                <p
                                                    class="text-xs font-medium text-slate-700 dark:text-slate-200 truncate">
                                                    {{ dbp.name }}</p>
                                                <p class="text-[11px] text-slate-400 dark:text-slate-500 truncate">
                                                    {{ [dbp.nif, dbp.email].filter(Boolean).join(' · ') || $t('No additional data') }}
                                                </p>
                                            </div>
                                        </button>
                                    </div>
                                    <div v-else-if="getProviderSearchState(rIdx).searched && !getProviderSearchState(rIdx).isSearching"
                                        class="px-3 py-3 text-center text-[11px] text-slate-400 dark:text-slate-500 italic">
                                        {{ $t('No providers found') }}
                                    </div>
                                    <div v-else-if="!otherProviders(rIdx).length && !getProviderSearchState(rIdx).query"
                                        class="px-3 py-3 text-[11px] text-slate-400 italic">
                                        {{ $t('Type at least 2 characters to search') }}
                                    </div>

                                    <div class="px-3 py-2 border-t border-slate-100 dark:border-white/5">
                                        <button @click.stop="toggleMergeMenu(rIdx)"
                                            class="text-[11px] text-slate-400 hover:text-slate-600 transition-colors cursor-pointer">{{
                                            $t('Cancel')
                                            }}</button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <template v-if="!isPrimaryProvider(rIdx)">
                        <p class="text-[11px] text-violet-700 dark:text-violet-300 italic">
                            {{ $t('Provider data is shared with the first file of this supplier. Edit the first file to update all.') }}
                        </p>
                    </template>

                    <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5 gap-4">
                        <div class="2xl:col-span-2">
                            <label class="text-[11px] text-violet-700 dark:text-violet-300 mb-1 block">{{ $t('Name') }} *</label>
                            <input v-model="result.extracted_provider.name" :data-field="`r${rIdx}.prov.name`"
                                :class="fieldClass(`r${rIdx}.prov.name`, inputClass)"
                                @input="clearError(`r${rIdx}.prov.name`)" />
                            <p v-if="hasError(`r${rIdx}.prov.name`)" class="text-[10px] text-red-500 mt-0.5">{{$t('Supplier name is required') }}</p>
                        </div>
                        <div>
                            <label class="text-[11px] text-violet-700 dark:text-violet-300 mb-1 block">NIF</label>
                            <input v-model="result.extracted_provider.nif" :class="inputClass" />
                        </div>
                        <div>
                            <label class="text-[11px] text-violet-700 dark:text-violet-300 mb-1 block">{{ $t('Email') }}</label>
                            <input v-model="result.extracted_provider.email" :class="inputClass" />
                        </div>
                        <div>
                            <label class="text-[11px] text-violet-700 dark:text-violet-300 mb-1 block">{{ $t('Phone') }}</label>
                            <input v-model="result.extracted_provider.phone" :class="inputClass" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="text-[11px] text-violet-700 dark:text-violet-300 mb-1 block">{{ $t('Address') }}</label>
                            <input v-model="result.extracted_provider.address" :class="inputClass" />
                        </div>
                        <div>
                            <label class="text-[11px] text-violet-700 dark:text-violet-300 mb-1 block">Web</label>
                            <input v-model="result.extracted_provider.website" :class="inputClass" />
                        </div>
                        <div>
                            <label class="text-[11px] text-violet-700 dark:text-violet-300 mb-1 block">{{ $t('Contact') }}</label>
                            <input v-model="result.extracted_provider.contact" :class="inputClass" />
                        </div>
                    </div>
                </div>

                <div v-if="registeredMaterials(result).length" :id="`section-${rIdx}-registered`"
                    class="border-t border-slate-100 dark:border-white/5">
                    <div class="px-4 sm:px-6 py-3 flex items-center gap-2 bg-emerald-50/50 dark:bg-emerald-950/10">
                        <CheckCircle class="w-4 h-4 text-emerald-500" />
                        <span
                            class="text-xs font-semibold text-emerald-700 dark:text-emerald-400 uppercase tracking-wider">
                            {{ $t('Registered Materials') }} ({{ filteredRegisteredMaterials(result).length }}<template
                                v-if="activeFilter">/{{ registeredMaterials(result).length }}</template>)
                        </span>
                    </div>

                    <div v-if="filteredRegisteredMaterials(result).length"
                        class="divide-y divide-slate-200/70 dark:divide-white/[0.06]">
                        <div v-for="(mat, matLocalIdx) in filteredRegisteredMaterials(result)" :key="mat.index" :class="matLocalIdx % 2 === 0
                            ? 'bg-white dark:bg-transparent'
                            : 'bg-slate-100 dark:bg-white/[0.05]'"
                            class="px-4 sm:px-6 py-4 hover:bg-indigo-50/40 dark:hover:bg-indigo-950/10 transition-colors group/row">
                            <div class="flex flex-col sm:flex-row gap-3 items-start">
                                <div class="flex-1 space-y-3 w-full min-w-0">
                                    <div v-if="mat.manual" class="flex items-center gap-2">
                                        <span
                                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-bold uppercase tracking-wider bg-indigo-100 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400">
                                            <UserPen class="w-2.5 h-2.5" />
                                            {{ $t('Manual') }}
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2">
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Name') }}
                                                *</label>
                                            <input v-model="mat.name"
                                                :data-field="`r${rIdx}.m${globalIdx(rIdx, mat)}.name`"
                                                :class="fieldClass(`r${rIdx}.m${globalIdx(rIdx, mat)}.name`, inputClass)"
                                                @input="clearError(`r${rIdx}.m${globalIdx(rIdx, mat)}.name`)" />
                                            <p v-if="hasError(`r${rIdx}.m${globalIdx(rIdx, mat)}.name`)"
                                                class="text-[10px] text-red-500 mt-0.5">{{ $t('Required') }}</p>
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Model')
                                                }}</label>
                                            <input v-model="mat.model" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Reference')
                                                }}</label>
                                            <input v-model="mat.reference" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Color')
                                                }}</label>
                                            <input v-model="mat.color" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Dimensions')
                                                }}</label>
                                            <input v-model="mat.dimensions" :class="inputClass" />
                                        </div>
                                    </div>

                                    <div>
                                        <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Material description') }}</label>
                                        <input v-model="mat.material_description" :class="inputClass"
                                            :placeholder="$t('Brief explanation of what this material is...')" />
                                    </div>

                                    <div
                                        class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-12 gap-3 items-start lg:items-end">
                                        <div class="col-span-2 sm:col-span-2 lg:col-span-3 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Qty')
                                                }}</label>
                                            <div class="flex gap-1 w-full">
                                                <input v-model.number="mat.quantity" type="number" step="0.01"
                                                    class="flex-1 min-w-0 w-full h-8 px-2 text-sm text-right rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 outline-none tabular-nums" />
                                                <select v-model="mat.unit"
                                                    class="w-[4.5rem] sm:w-[5rem] shrink-0 min-w-0 h-8 px-1 text-xs rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 outline-none cursor-pointer">
                                                    <option v-for="u in unitOptions" :key="u" :value="u"
                                                        class="bg-white dark:bg-slate-800">{{ u }}</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-span-1 sm:col-span-1 lg:col-span-1 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Disc')
                                                }} %</label>
                                            <input v-model.number="mat.discount" type="number" step="0.01"
                                                :class="inputSmClass" />
                                        </div>
                                        <div class="col-span-1 sm:col-span-1 lg:col-span-2 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Price')
                                                }} €</label>
                                            <input v-model.number="mat.price" type="number" step="0.01"
                                                :class="inputSmClass" />
                                        </div>

                                        <div class="col-span-2 sm:col-span-4 lg:col-span-6 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Catalog match')
                                                }}</label>

                                            <template v-if="mat.action === 'create'">
                                                <div class="flex flex-col gap-1.5 h-full justify-end">
                                                    <div class="flex items-center justify-between">
                                                        <span
                                                            class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400 w-fit">
                                                            {{ $t('Create New') }}
                                                        </span>
                                                        <button @click="revertToMatch(rIdx, globalIdx(rIdx, mat))"
                                                            class="text-[10px] text-indigo-500 hover:text-indigo-600 dark:hover:text-indigo-400 font-medium hover:underline transition-all cursor-pointer">
                                                            {{ $t('Cancel and Link') }}
                                                        </button>
                                                    </div>
                                                    <div class="relative"
                                                        :data-field="`r${rIdx}.m${globalIdx(rIdx, mat)}.proposed_name`">
                                                        <Plus
                                                            class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-amber-400 pointer-events-none" />
                                                        <input type="text" v-model="mat.proposed_name"
                                                            :placeholder="mat.name || mat.provider_description || $t('New material name...')"
                                                            :class="hasError(`r${rIdx}.m${globalIdx(rIdx, mat)}.proposed_name`)
                                                                ? 'w-full min-w-0 h-8 pl-8 pr-3 text-xs rounded-lg border-2 border-red-400 dark:border-red-500 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-red-400/20 outline-none transition-all'
                                                                : 'w-full min-w-0 h-8 pl-8 pr-3 text-xs rounded-lg border-2 border-amber-200 dark:border-amber-700/40 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-amber-400/30 focus:border-amber-400 outline-none transition-all'"
                                                            @input="clearError(`r${rIdx}.m${globalIdx(rIdx, mat)}.proposed_name`)" />
                                                    </div>
                                                </div>
                                            </template>

                                            <template v-else>
                                                <template v-if="!isEditingMatch(rIdx, globalIdx(rIdx, mat))">
                                                    <div
                                                        class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-200 dark:border-emerald-800/30 min-h-[2rem]">
                                                        <CheckCircle class="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                                                        <span
                                                            class="text-xs text-emerald-700 dark:text-emerald-300 flex-1 flex items-center gap-2 min-w-0">
                                                            <span class="truncate">{{ mat.selected_match_name ||
                                                                mat.catalog_matches?.[0]?.name || '—' }}</span>
                                                            <span v-if="mat.catalog_matches?.length > 1"
                                                                class="shrink-0 inline-flex items-center justify-center px-1.5 py-0.5 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-700 dark:text-indigo-300 text-[9px] font-bold">
                                                                +{{ mat.catalog_matches.length - 1 }} {{ $t('options')
                                                                }}
                                                            </span>
                                                        </span>
                                                        <button @click.stop="startEditMatch(rIdx, globalIdx(rIdx, mat))"
                                                            class="shrink-0 p-1 rounded-md text-emerald-400 hover:text-indigo-500 hover:bg-indigo-50 dark:hover:bg-indigo-950/30 transition-colors cursor-pointer"
                                                            :title="$t('Edit match')">
                                                            <Pencil class="w-3.5 h-3.5" />
                                                        </button>
                                                    </div>
                                                </template>

                                                <template v-else>
                                                    <div
                                                        class="rounded-xl border border-indigo-200 dark:border-indigo-700/40 bg-indigo-50/40 dark:bg-indigo-950/10 p-3 space-y-2 relative z-10">
                                                        <p
                                                            class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 uppercase tracking-wider flex items-center gap-1.5">
                                                            <Pencil class="w-3 h-3" />
                                                            {{ $t('Select the correct match') }}
                                                        </p>

                                                        <div v-if="mat.catalog_matches?.length"
                                                            class="flex flex-col gap-1 max-h-40 overflow-y-auto pr-1">
                                                            <button v-for="match in mat.catalog_matches" :key="match.id"
                                                                @click="selectMatchFromSuggestions(rIdx, globalIdx(rIdx, mat), match)"
                                                                class="w-full text-left px-3 py-2 rounded-lg border-2 transition-all flex items-start gap-2.5 group/match cursor-pointer"
                                                                :class="mat.selected_match === match.id
                                                                    ? 'border-emerald-400 dark:border-emerald-600 bg-emerald-50 dark:bg-emerald-950/30'
                                                                    : 'border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 hover:border-indigo-300 dark:hover:border-indigo-600/50 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20'">
                                                                <div class="shrink-0 mt-0.5 w-4 h-4 rounded-full border-2 flex items-center justify-center transition-colors"
                                                                    :class="mat.selected_match === match.id ? 'border-emerald-500 bg-emerald-500' : 'border-slate-300 dark:border-white/20 group-hover/match:border-indigo-400'">
                                                                    <div v-if="mat.selected_match === match.id"
                                                                        class="w-1.5 h-1.5 rounded-full bg-white"></div>
                                                                </div>
                                                                <div class="min-w-0 flex-1">
                                                                    <p class="text-xs font-medium text-slate-800 dark:text-slate-100 truncate"
                                                                        :class="mat.selected_match === match.id ? 'text-emerald-800 dark:text-emerald-200' : ''">
                                                                        {{ match.name }}{{ match.model ? `
                                                                        (${match.model})` : '' }}
                                                                    </p>
                                                                    <p
                                                                        class="text-[11px] text-slate-400 dark:text-slate-500 truncate mt-0.5">
                                                                        {{ [match.color, match.dimensions,
                                                                        match.description].filter(Boolean).join(' · ')
                                                                        || `ID: ${match.id}` }}
                                                                    </p>
                                                                </div>
                                                                <CheckCircle v-if="mat.selected_match === match.id"
                                                                    class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" />
                                                            </button>
                                                        </div>

                                                        <div class="relative pt-1">
                                                            <p class="text-[11px] text-slate-400 mb-1">{{ $t('Or search the catalog:') }}</p>
                                                            <div class="relative">
                                                                <Search
                                                                    class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-400 pointer-events-none" />
                                                                <input type="text"
                                                                    v-model="getSearchState(rIdx, globalIdx(rIdx, mat)).query"
                                                                    @input="onSearchInput(rIdx, globalIdx(rIdx, mat))"
                                                                    @focus="getSearchState(rIdx, globalIdx(rIdx, mat)).showDropdown = getSearchState(rIdx, globalIdx(rIdx, mat)).results.length > 0"
                                                                    @blur="closeDropdown(rIdx, globalIdx(rIdx, mat))"
                                                                    :placeholder="$t('Search materials...')"
                                                                    class="w-full min-w-0 h-8 pl-8 pr-8 text-xs rounded-lg border-2 border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-indigo-400/30 focus:border-indigo-400 outline-none transition-all" />
                                                                <Loader2
                                                                    v-if="getSearchState(rIdx, globalIdx(rIdx, mat)).isSearching"
                                                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-indigo-400 animate-spin" />
                                                            </div>

                                                            <div v-if="getSearchState(rIdx, globalIdx(rIdx, mat)).showDropdown"
                                                                class="absolute z-50 mt-1 w-full max-h-48 overflow-y-auto rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-800 shadow-xl">
                                                                <button
                                                                    v-for="searchMat in getSearchState(rIdx, globalIdx(rIdx, mat)).results"
                                                                    :key="searchMat.id"
                                                                    @mousedown.prevent="selectMaterial(rIdx, globalIdx(rIdx, mat), searchMat)"
                                                                    class="w-full text-left px-3 py-2.5 flex items-start gap-2.5 hover:bg-indigo-50 dark:hover:bg-indigo-950/20 transition-colors border-b border-slate-100 dark:border-white/5 last:border-0 cursor-pointer">
                                                                    <Package
                                                                        class="w-4 h-4 text-slate-400 shrink-0 mt-0.5" />
                                                                    <div class="min-w-0 flex-1">
                                                                        <p
                                                                            class="text-xs font-medium text-slate-700 dark:text-slate-200 truncate">
                                                                            {{ searchMat.name }} {{ searchMat.model ?
                                                                            `(${searchMat.model})` : '' }}</p>
                                                                        <p
                                                                            class="text-[11px] text-slate-400 dark:text-slate-500 truncate">
                                                                            {{ [searchMat.color, searchMat.dimensions,
                                                                            searchMat.description].filter(Boolean).join('· ') || `ID: ${searchMat.id}` }}</p>
                                                                    </div>
                                                                </button>
                                                                <div v-if="!getSearchState(rIdx, globalIdx(rIdx, mat)).results.length && !getSearchState(rIdx, globalIdx(rIdx, mat)).isSearching"
                                                                    class="px-3 py-3 text-center text-[11px] text-slate-400 dark:text-slate-500 italic">
                                                                    {{ $t('No materials found') }}
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div
                                                            class="mt-2 pt-2 border-t border-indigo-200/50 dark:border-indigo-700/30">
                                                            <button
                                                                @click.prevent="setAsNewMaterial(rIdx, globalIdx(rIdx, mat))"
                                                                class="w-full flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg border border-dashed border-indigo-300 dark:border-indigo-600/50 text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:bg-indigo-100 dark:hover:bg-indigo-900/40 transition-colors cursor-pointer">
                                                                <Plus class="w-3 h-3" />
                                                                {{ $t('Not there? Create as new material') }}
                                                            </button>
                                                        </div>

                                                        <div class="flex justify-end pt-1">
                                                            <button @click="cancelEditMatch(rIdx, globalIdx(rIdx, mat))"
                                                                class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium text-slate-500 hover:text-slate-700 transition-colors cursor-pointer">
                                                                <X class="w-3.5 h-3.5" />
                                                                {{ $t('Cancel') }}
                                                            </button>
                                                        </div>
                                                    </div>
                                                </template>
                                            </template>
                                        </div>

                                    </div>
                                </div>
                                <div class="flex sm:flex-col justify-end w-full sm:w-auto mt-2 sm:mt-5">
                                    <button @click="confirmRemoveMaterial(rIdx, globalIdx(rIdx, mat))"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 transition-colors sm:opacity-0 sm:group-hover/row:opacity-100 cursor-pointer"
                                        :title="$t('Remove')">
                                        <Trash2 class="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-if="activeFilter && !filteredRegisteredMaterials(result).length"
                        class="px-6 py-4 text-center text-xs text-slate-400 dark:text-slate-500 italic">
                        {{ $t('No materials match the filter') }}
                    </div>
                </div>

                <div v-if="newMaterials(result).length" :id="`section-${rIdx}-new`"
                    class="border-t border-slate-100 dark:border-white/5">
                    <div class="px-4 sm:px-6 py-3 flex items-center gap-2 bg-amber-50/50 dark:bg-amber-950/10">
                        <AlertTriangle class="w-4 h-4 text-amber-500" />
                        <span class="text-xs font-semibold text-amber-700 dark:text-amber-400 uppercase tracking-wider">
                            {{ $t('New Materials Detected') }} ({{ filteredNewMaterials(result).length }}<template
                                v-if="activeFilter">/{{ newMaterials(result).length }}</template>)
                        </span>
                    </div>

                    <div v-if="filteredNewMaterials(result).length"
                        class="divide-y divide-slate-200/70 dark:divide-white/[0.06]">
                        <div v-for="(mat, matLocalIdx) in filteredNewMaterials(result)" :key="mat.index" :class="matLocalIdx % 2 === 0
                            ? 'bg-white dark:bg-transparent'
                            : 'bg-slate-100 dark:bg-white/[0.05]'"
                            class="px-4 sm:px-6 py-4 hover:bg-amber-50/50 dark:hover:bg-amber-950/10 transition-colors group/row">
                            <div class="flex flex-col sm:flex-row gap-3 items-start">
                                <div class="flex-1 space-y-3 w-full min-w-0">
                                    <div v-if="mat.manual" class="flex items-center gap-2">
                                        <span
                                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-bold uppercase tracking-wider bg-indigo-100 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400">
                                            <UserPen class="w-2.5 h-2.5" />
                                            {{ $t('Manual') }}
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2">
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Name') }}
                                                *</label>
                                            <input v-model="mat.name"
                                                :data-field="`r${rIdx}.m${globalIdx(rIdx, mat)}.name`"
                                                :class="fieldClass(`r${rIdx}.m${globalIdx(rIdx, mat)}.name`, inputClass)"
                                                @input="clearError(`r${rIdx}.m${globalIdx(rIdx, mat)}.name`)" />
                                            <p v-if="hasError(`r${rIdx}.m${globalIdx(rIdx, mat)}.name`)"
                                                class="text-[10px] text-red-500 mt-0.5">{{ $t('Required') }}</p>
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Model')
                                                }}</label>
                                            <input v-model="mat.model" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Reference')
                                                }}</label>
                                            <input v-model="mat.reference" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Color')
                                                }}</label>
                                            <input v-model="mat.color" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Dimensions')
                                                }}</label>
                                            <input v-model="mat.dimensions" :class="inputClass" />
                                        </div>
                                    </div>

                                    <div>
                                        <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Material description') }}</label>
                                        <input v-model="mat.material_description" :class="inputClass"
                                            :placeholder="$t('Brief explanation of what this material is...')" />
                                    </div>

                                    <div
                                        class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-12 gap-3 items-start lg:items-end">
                                        <div class="col-span-2 sm:col-span-2 lg:col-span-3 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Qty')
                                                }}</label>
                                            <div class="flex gap-1 w-full">
                                                <input v-model.number="mat.quantity" type="number" step="0.01"
                                                    class="flex-1 min-w-0 w-full h-8 px-2 text-sm text-right rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 outline-none tabular-nums" />
                                                <select v-model="mat.unit"
                                                    class="w-[4.5rem] sm:w-[5rem] shrink-0 min-w-0 h-8 px-1 text-xs rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 outline-none cursor-pointer">
                                                    <option v-for="u in unitOptions" :key="u" :value="u"
                                                        class="bg-white dark:bg-slate-800">{{ u }}</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-span-1 sm:col-span-1 lg:col-span-1 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Disc')
                                                }} %</label>
                                            <input v-model.number="mat.discount" type="number" step="0.01"
                                                :class="inputSmClass" />
                                        </div>
                                        <div class="col-span-1 sm:col-span-1 lg:col-span-2 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Price')
                                                }} €</label>
                                            <input v-model.number="mat.price" type="number" step="0.01"
                                                :class="inputSmClass" />
                                        </div>

                                        <div class="col-span-2 sm:col-span-4 lg:col-span-6 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Action required')
                                                }}</label>

                                            <div v-if="mat.action === 'link' && mat.selected_match">
                                                <div
                                                    class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-200 dark:border-emerald-800/30 min-h-[2rem]">
                                                    <Link2 class="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                                                    <span
                                                        class="text-xs text-emerald-700 dark:text-emerald-300 truncate flex-1">
                                                        {{ mat.selected_match_name }}
                                                    </span>
                                                    <button @click="clearLink(rIdx, globalIdx(rIdx, mat))"
                                                        class="shrink-0 p-0.5 rounded text-emerald-400 hover:text-red-500 transition-colors cursor-pointer"
                                                        :title="$t('Remove link')">
                                                        <X class="w-3.5 h-3.5" />
                                                    </button>
                                                </div>
                                            </div>

                                            <div v-else class="flex flex-col sm:flex-row sm:items-center gap-2">
                                                <span
                                                    class="shrink-0 text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400 w-fit">
                                                    {{ $t('No match') }}
                                                </span>
                                                <select v-model="mat.action"
                                                    :class="hasError(`r${rIdx}.m${globalIdx(rIdx, mat)}.match`)
                                                        ? 'flex-1 w-full min-w-0 h-8 px-2 text-xs rounded-lg border-2 border-red-400 dark:border-red-500 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-red-400/20 outline-none cursor-pointer'
                                                        : 'flex-1 w-full min-w-0 h-8 px-2 text-xs rounded-lg border-2 border-amber-300 dark:border-amber-700/50 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-amber-400/30 outline-none cursor-pointer'"
                                                    @change="clearError(`r${rIdx}.m${globalIdx(rIdx, mat)}.match`)">
                                                    <option value="create"
                                                        class="bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200">
                                                        {{
                                                        $t('Create New') }}</option>
                                                    <option value="search"
                                                        class="bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200">
                                                        {{
                                                        $t('Link to Existing') }}</option>
                                                </select>
                                            </div>
                                            <p v-if="hasError(`r${rIdx}.m${globalIdx(rIdx, mat)}.match`)"
                                                class="text-[10px] text-red-500 mt-0.5">{{ $t('You must select a material from the catalog') }}</p>
                                        </div>
                                    </div>

                                    <div v-if="mat.action === 'create' && !mat.selected_match">
                                        <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Catalog name')
                                            }}</label>
                                        <div class="relative"
                                            :data-field="`r${rIdx}.m${globalIdx(rIdx, mat)}.proposed_name`">
                                            <Plus
                                                class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-amber-400 pointer-events-none" />
                                            <input type="text" v-model="mat.proposed_name"
                                                :placeholder="mat.name || mat.provider_description || $t('New material name...')"
                                                :class="hasError(`r${rIdx}.m${globalIdx(rIdx, mat)}.proposed_name`)
                                                    ? 'w-full min-w-0 h-8 pl-8 pr-3 text-xs rounded-lg border-2 border-red-400 dark:border-red-500 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-red-400/20 outline-none transition-all'
                                                    : 'w-full min-w-0 h-8 pl-8 pr-3 text-xs rounded-lg border-2 border-amber-200 dark:border-amber-700/40 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-amber-400/30 focus:border-amber-400 outline-none transition-all'"
                                                @input="clearError(`r${rIdx}.m${globalIdx(rIdx, mat)}.proposed_name`)" />
                                        </div>
                                        <p v-if="hasError(`r${rIdx}.m${globalIdx(rIdx, mat)}.proposed_name`)"
                                            class="mt-0.5 text-[10px] text-red-500">{{ $t('A name is required to create a new material')
                                            }}</p>
                                        <p v-else class="mt-1 text-[11px] text-slate-400 dark:text-slate-500">
                                            {{ $t('Leave empty to use the description as name') }}
                                        </p>
                                    </div>

                                    <div v-if="mat.action === 'search' && !mat.selected_match" class="relative">
                                        <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Search in catalog')
                                            }}</label>
                                        <div class="relative">
                                            <Search
                                                class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-amber-400 pointer-events-none" />
                                            <input type="text"
                                                v-model="getSearchState(rIdx, globalIdx(rIdx, mat)).query"
                                                @input="onSearchInput(rIdx, globalIdx(rIdx, mat))"
                                                @focus="getSearchState(rIdx, globalIdx(rIdx, mat)).showDropdown = getSearchState(rIdx, globalIdx(rIdx, mat)).results.length > 0"
                                                @blur="closeDropdown(rIdx, globalIdx(rIdx, mat))"
                                                :placeholder="$t('Search materials...')"
                                                class="w-full min-w-0 h-8 pl-8 pr-8 text-xs rounded-lg border-2 border-amber-200 dark:border-amber-700/40 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-amber-400/30 focus:border-amber-400 outline-none transition-all" />
                                            <Loader2 v-if="getSearchState(rIdx, globalIdx(rIdx, mat)).isSearching"
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-amber-400 animate-spin" />
                                        </div>
                                        <div v-if="getSearchState(rIdx, globalIdx(rIdx, mat)).showDropdown"
                                            class="absolute z-50 mt-1 w-full max-h-48 overflow-y-auto rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-800 shadow-xl shadow-slate-200/50 dark:shadow-black/30">
                                            <button
                                                v-for="searchMat in getSearchState(rIdx, globalIdx(rIdx, mat)).results"
                                                :key="searchMat.id"
                                                @mousedown.prevent="selectMaterial(rIdx, globalIdx(rIdx, mat), searchMat)"
                                                class="w-full text-left px-3 py-2.5 flex items-start gap-2.5 hover:bg-amber-50 dark:hover:bg-amber-950/20 transition-colors border-b border-slate-100 dark:border-white/5 last:border-0 cursor-pointer">
                                                <Package class="w-4 h-4 text-slate-400 shrink-0 mt-0.5" />
                                                <div class="min-w-0 flex-1">
                                                    <p
                                                        class="text-xs font-medium text-slate-700 dark:text-slate-200 truncate">
                                                        {{ searchMat.name }} {{ searchMat.model ? `(${searchMat.model})`
                                                        : '' }}
                                                    </p>
                                                    <p class="text-[11px] text-slate-400 dark:text-slate-500 truncate">
                                                        {{ [searchMat.color, searchMat.dimensions,
                                                        searchMat.description].filter(Boolean).join(' · ') || `ID:
                                                        ${searchMat.id}` }}
                                                    </p>
                                                </div>
                                            </button>
                                            <div v-if="!getSearchState(rIdx, globalIdx(rIdx, mat)).results.length && !getSearchState(rIdx, globalIdx(rIdx, mat)).isSearching"
                                                class="px-3 py-3 text-center text-[11px] text-slate-400 dark:text-slate-500 italic">
                                                {{ $t('No materials found') }}
                                            </div>
                                        </div>
                                        <p v-if="!getSearchState(rIdx, globalIdx(rIdx, mat)).showDropdown
                                            && !getSearchState(rIdx, globalIdx(rIdx, mat)).isSearching
                                            && getSearchState(rIdx, globalIdx(rIdx, mat)).query.length === 0"
                                            class="mt-1 text-[11px] text-slate-400 dark:text-slate-500">
                                            {{ $t('Type at least 2 characters to search') }}
                                        </p>
                                    </div>
                                </div>
                                <div class="flex sm:flex-col justify-end w-full sm:w-auto mt-2 sm:mt-5">
                                    <button @click="confirmRemoveMaterial(rIdx, globalIdx(rIdx, mat))"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 transition-colors sm:opacity-0 sm:group-hover/row:opacity-100 cursor-pointer"
                                        :title="$t('Remove')">
                                        <Trash2 class="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-if="activeFilter && !filteredNewMaterials(result).length"
                        class="px-6 py-4 text-center text-xs text-slate-400 dark:text-slate-500 italic">
                        {{ $t('No materials match the filter') }}
                    </div>

                    <div class="px-4 sm:px-6 py-3 border-t border-slate-100 dark:border-white/5">
                        <button @click="addProviderMaterial(rIdx)"
                            class="flex items-center gap-2 px-4 py-2 rounded-xl border border-dashed border-slate-300 dark:border-white/15 text-xs text-slate-500 dark:text-slate-400 hover:text-indigo-500 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-500/40 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20 transition-colors cursor-pointer">
                            <Plus class="w-3.5 h-3.5" />
                            {{ $t('Add material manually') }}
                        </button>
                    </div>
                </div>

                <div v-if="!newMaterials(result).length" class="border-t border-slate-100 dark:border-white/5">
                    <div class="px-4 sm:px-6 py-3">
                        <button @click="addProviderMaterial(rIdx)"
                            class="flex items-center gap-2 px-4 py-2 rounded-xl border border-dashed border-slate-300 dark:border-white/15 text-xs text-slate-500 dark:text-slate-400 hover:text-indigo-500 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-500/40 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20 transition-colors cursor-pointer">
                            <Plus class="w-3.5 h-3.5" />
                            {{ $t('Add material manually') }}
                        </button>
                    </div>
                </div>

                <div v-if="!result.materials.length"
                    class="px-4 sm:px-6 py-8 text-center border-t border-slate-100 dark:border-white/5">
                    <Package class="w-8 h-8 text-slate-300 dark:text-slate-600 mx-auto mb-2" />
                    <p class="text-sm text-slate-400 mb-3">{{ $t('No materials were extracted from this document.') }}
                    </p>
                    <button @click="addProviderMaterial(rIdx)"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-dashed border-slate-300 dark:border-white/15 text-xs text-slate-500 dark:text-slate-400 hover:text-indigo-500 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-500/40 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20 transition-colors cursor-pointer">
                        <Plus class="w-3.5 h-3.5" />
                        {{ $t('Add material manually') }}
                    </button>
                </div>
            </div>
        </div>

        <ConfirmationModal :show="showDeleteModal" :title="$t('Are you sure you want to delete this material?')"
            :message="$t('This material will be removed from the import results.')" :confirm-text="$t('Delete')"
            :cancel-text="$t('Cancel')" @close="showDeleteModal = false" @confirm="executeRemoveMaterial" />
    </div>
</template>
