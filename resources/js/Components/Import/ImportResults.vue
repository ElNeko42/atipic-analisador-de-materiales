<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue';
import axios from 'axios';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import {
    CheckCircle, AlertTriangle, Building2, FileText, ChevronDown, ChevronUp,
    Search, X, Package, Plus, Trash2, Link2, Loader2, UserPen, ExternalLink,
    Pencil, ArrowUp,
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
    props.results.map(r => ({
        ...r,
        expanded: true,
        proveedor_extraido: { ...r.proveedor_extraido },
        productos: r.productos.map(p => ({
            ...p,
            original_match: !!p.tiene_match,
            action: p.tiene_match ? 'link' : 'create',
            selected_match: p.coincidencias_catalogo?.[0]?.id || null,
            selected_match_name: p.coincidencias_catalogo?.[0]?.name || null,
            nombre_propuesto: p.nombre_propuesto || p.nombre || '',
            descripcion_proveedor: p.descripcion_proveedor || p.descripcion || '',
            descripcion_material: p.descripcion_material || '',
            keywords: Array.isArray(p.keywords) ? [...p.keywords] : (p.keyword ? [p.keyword] : []),
        })),
    }))
);

const registeredProducts = (result) =>
    result.productos.filter(p => p.original_match);

const newProducts = (result) =>
    result.productos.filter(p => !p.original_match);

const toggleExpanded = (idx) => {
    editableResults.value[idx].expanded = !editableResults.value[idx].expanded;
};

const globalIdx = (rIdx, prod) => {
    return editableResults.value[rIdx].productos.indexOf(prod);
};

const relinkProduct = (rIdx, pIdx, matchId, matchName) => {
    const prod = editableResults.value[rIdx].productos[pIdx];
    prod.tiene_match = true;
    prod.action = 'link';
    prod.selected_match = matchId;
    prod.selected_match_name = matchName;
};

const addProduct = (rIdx) => {
    const productos = editableResults.value[rIdx].productos;
    const maxIndex = productos.length > 0
        ? Math.max(...productos.map(p => p.index ?? 0))
        : 0;

    productos.push({
        index: maxIndex + 1,
        referencia: '',
        nombre: '',
        modelo: '',
        descripcion_proveedor: '',
        descripcion_material: '',
        color: '',
        dimensiones: '',
        keyword: '',
        keywords: [],
        nombre_propuesto: '',
        precio: 0,
        unidad: 'ud',
        cantidad: 1,
        descuento: 0,
        coincidencias_catalogo: [],
        tiene_match: false,
        original_match: false,
        action: 'create',
        selected_match: null,
        selected_match_name: null,
        manual: true,
    });
};

const deleteTarget = ref(null);
const showDeleteModal = ref(false);

const confirmRemoveProduct = (rIdx, pIdx) => {
    deleteTarget.value = { rIdx, pIdx };
    showDeleteModal.value = true;
};

const executeRemoveProduct = () => {
    if (deleteTarget.value) {
        const { rIdx, pIdx } = deleteTarget.value;
        editableResults.value[rIdx].productos.splice(pIdx, 1);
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
defineExpose({ triggerSave });

const internalSearch = ref(props.searchFilter || '');

watch(() => props.searchFilter, (val) => {
    if (val !== internalSearch.value) internalSearch.value = val;
});

const activeFilter = computed(() => internalSearch.value || props.searchFilter || '');

const matchesFilter = (prod) => {
    if (!activeFilter.value?.trim()) return true;
    const q = activeFilter.value.toLowerCase();
    return (prod.nombre || '').toLowerCase().includes(q)
        || (prod.nombre_propuesto || '').toLowerCase().includes(q)
        || (prod.descripcion_proveedor || '').toLowerCase().includes(q)
        || (prod.referencia || '').toLowerCase().includes(q);
};

const filteredRegistered = (result) =>
    registeredProducts(result).filter(matchesFilter);

const filteredNew = (result) =>
    newProducts(result).filter(matchesFilter);

const filteredTotal = computed(() =>
    editableResults.value.reduce((sum, r) => sum + r.productos.filter(matchesFilter).length, 0)
);

const matchEditMode = ref({});
const matchEditOriginal = ref({});

const isEditingMatch = (rIdx, pIdx) => !!matchEditMode.value[`${rIdx}_${pIdx}`];

const startEditMatch = (rIdx, pIdx) => {
    const key = `${rIdx}_${pIdx}`;
    const prod = editableResults.value[rIdx].productos[pIdx];
    matchEditOriginal.value[key] = {
        selected_match: prod.selected_match,
        selected_match_name: prod.selected_match_name,
    };
    matchEditMode.value[key] = true;
    const state = getSearchState(rIdx, pIdx);
    state.query = '';
    state.results = [];
    state.showDropdown = false;
};

const cancelEditMatch = (rIdx, pIdx) => {
    const key = `${rIdx}_${pIdx}`;
    const original = matchEditOriginal.value[key];
    if (original) {
        const prod = editableResults.value[rIdx].productos[pIdx];
        prod.selected_match = original.selected_match;
        prod.selected_match_name = original.selected_match_name;
        prod.tiene_match = true;
        prod.action = 'link';
    }
    matchEditMode.value[key] = false;
    const state = getSearchState(rIdx, pIdx);
    state.showDropdown = false;
    state.query = '';
    state.results = [];
};

const selectMatchFromSuggestions = (rIdx, pIdx, match) => {
    relinkProduct(rIdx, pIdx, match.id, match.name + (match.model ? ` (${match.model})` : ''));
    matchEditMode.value[`${rIdx}_${pIdx}`] = false;
    const state = getSearchState(rIdx, pIdx);
    state.showDropdown = false;
    state.query = '';
    state.results = [];
};

const setAsNewMaterial = (rIdx, pIdx) => {
    const prod = editableResults.value[rIdx].productos[pIdx];
    prod.action = 'create';
    prod.selected_match = null;
    prod.selected_match_name = null;
    prod.tiene_match = false;
    matchEditMode.value[`${rIdx}_${pIdx}`] = false;
};

const revertToMatch = (rIdx, pIdx) => {
    const prod = editableResults.value[rIdx].productos[pIdx];
    prod.action = 'link';
    prod.tiene_match = true;
    if (prod.coincidencias_catalogo?.length) {
        prod.selected_match = prod.coincidencias_catalogo[0].id;
        prod.selected_match_name = prod.coincidencias_catalogo[0].name + (prod.coincidencias_catalogo[0].model ? ` (${prod.coincidencias_catalogo[0].model})` : '');
    }
};

const scrollToSection = (rIdx, type) => {
    const el = document.getElementById(`section-${rIdx}-${type}`);
    if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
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
        if (!result.proveedor_extraido?.nombre?.trim()) {
            errs[`r${rIdx}.prov.nombre`] = 'Required';
        }

        result.productos.forEach((prod, pIdx) => {
            const key = `r${rIdx}.p${pIdx}`;

            if (!prod.nombre?.trim()) {
                errs[`${key}.nombre`] = 'Required';
            }

            const action = prod.action;

            if ((action === 'link' || action === 'search') && !prod.selected_match) {
                errs[`${key}.match`] = 'Select a material';
            }

            if (action === 'create' && !prod.selected_match) {
                const hasName = prod.nombre_propuesto?.trim() || prod.nombre?.trim() || prod.descripcion_proveedor?.trim();
                if (!hasName) {
                    errs[`${key}.nombre_propuesto`] = 'Required';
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

const totalProducts = computed(() =>
    editableResults.value.reduce((sum, r) => sum + r.productos.length, 0)
);

const totalMatched = computed(() =>
    editableResults.value.reduce((sum, r) => sum + registeredProducts(r).length, 0)
);

const totalNew = computed(() =>
    editableResults.value.reduce((sum, r) => sum + newProducts(r).length, 0)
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

const getSearchState = (rIdx, pIdx) => {
    const key = `${rIdx}_${pIdx}`;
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

const searchMaterials = async (rIdx, pIdx) => {
    const state = getSearchState(rIdx, pIdx);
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
        state.showDropdown = state.results.length > 0;
    } catch (e) {
        console.error('Error searching materials:', e);
        state.results = [];
    } finally {
        state.isSearching = false;
    }
};

const onSearchInput = (rIdx, pIdx) => {
    const state = getSearchState(rIdx, pIdx);
    if (state.debounceTimer) clearTimeout(state.debounceTimer);
    state.debounceTimer = setTimeout(() => searchMaterials(rIdx, pIdx), 300);
};

const selectMaterial = (rIdx, pIdx, material) => {
    const prod = editableResults.value[rIdx].productos[pIdx];
    prod.selected_match = material.id;
    prod.selected_match_name = material.name + (material.model ? ` (${material.model})` : '');
    prod.tiene_match = true;
    prod.action = 'link';

    if (!prod.coincidencias_catalogo) prod.coincidencias_catalogo = [];
    if (!prod.coincidencias_catalogo.some(m => m.id === material.id)) {
        prod.coincidencias_catalogo.unshift(material);
    }

    const state = getSearchState(rIdx, pIdx);
    state.showDropdown = false;
    state.query = '';
    state.results = [];

    if (matchEditMode.value[`${rIdx}_${pIdx}`]) {
        matchEditMode.value[`${rIdx}_${pIdx}`] = false;
    }
};

const clearLink = (rIdx, pIdx) => {
    const prod = editableResults.value[rIdx].productos[pIdx];
    prod.selected_match = null;
    prod.selected_match_name = null;
    prod.tiene_match = false;
    prod.action = 'create';

    const state = getSearchState(rIdx, pIdx);
    state.query = '';
    state.results = [];
    state.showDropdown = false;
};

const closeDropdown = (rIdx, pIdx) => {
    setTimeout(() => {
        const state = getSearchState(rIdx, pIdx);
        state.showDropdown = false;
    }, 200);
};

const inputClass = 'w-full min-w-0 h-8 px-2.5 text-sm rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-400/60 outline-none transition-all';
const inputSmClass = 'w-full min-w-0 h-8 px-2 text-sm text-right rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 outline-none transition-all tabular-nums';
const unitOptions = ['ud', 'metro', 'm2', 'm3', 'kg', 'g', 'l', 'ml', 'cm', 'mm', 'rollo', 'caja', 'palet', 'saco', 'bobina', 'bote', 'par'];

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
    <div ref="rootEl" class="space-y-6 relative">
        <Transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0 translate-y-2"
            enter-to-class="opacity-100 translate-y-0"
            leave-active-class="transition ease-in duration-150"
            leave-from-class="opacity-100 translate-y-0"
            leave-to-class="opacity-0 translate-y-2"
        >
            <button
                v-if="showScrollTop"
                @click="scrollToTop"
                class="fixed bottom-6 right-6 z-50 flex h-10 w-10 items-center justify-center rounded-full bg-indigo-600 text-white shadow-lg shadow-indigo-500/30 hover:bg-indigo-700 transition-all active:scale-95"
                :title="$t('Scroll to top')"
            >
                <ArrowUp class="w-5 h-5" />
            </button>
        </Transition>

        <div v-if="serverError"
            class="flex items-start gap-3 px-4 py-3 rounded-xl bg-red-50 dark:bg-red-950/20 border border-red-200 dark:border-red-800/30"
        >
            <AlertTriangle class="w-5 h-5 text-red-500 shrink-0 mt-0.5" />
            <div class="flex-1 min-w-0">
                <p class="text-sm font-medium text-red-700 dark:text-red-300">{{ $t('Error saving import') }}</p>
                <p class="text-xs text-red-600 dark:text-red-400 mt-1 whitespace-pre-line">{{ serverError }}</p>
            </div>
            <button @click="emit('clear-error')" class="shrink-0 p-1 rounded text-red-400 hover:text-red-600 transition-colors">
                <X class="w-4 h-4" />
            </button>
        </div>

        <div v-if="Object.keys(errors).length > 0"
            class="flex items-center gap-2 px-4 py-2.5 rounded-xl bg-red-50 dark:bg-red-950/20 border border-red-200 dark:border-red-800/30"
        >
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
                        {{ filteredTotal }} / {{ totalProducts }} {{ $t('products') }}
                    </template>
                    <template v-else>
                        {{ totalProducts }} {{ $t('products') }} ·
                        <span class="text-emerald-600 dark:text-emerald-400">{{ totalMatched }} {{ $t('matched') }}</span> ·
                        <span class="text-amber-600 dark:text-amber-400">{{ totalNew }} {{ $t('new') }}</span>
                    </template>
                </p>
            </div>
        </div>

        <div class="relative">
            <Search class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400 pointer-events-none" />
            <input
                v-model="internalSearch"
                type="text"
                :placeholder="$t('Filter by material name, reference...')"
                class="w-full h-10 pl-9 pr-9 text-sm rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-400/60 outline-none transition-all shadow-sm"
            />
            <Transition
                enter-active-class="transition ease-out duration-150"
                enter-from-class="opacity-0 scale-75"
                enter-to-class="opacity-100 scale-100"
                leave-active-class="transition ease-in duration-100"
                leave-from-class="opacity-100 scale-100"
                leave-to-class="opacity-0 scale-75"
            >
                <button
                    v-if="internalSearch"
                    @click="internalSearch = ''"
                    class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-full bg-slate-100 dark:bg-white/10 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors"
                >
                    <X class="w-3.5 h-3.5" />
                </button>
            </Transition>
        </div>
        <div v-if="activeFilter" class="flex items-center gap-2 -mt-3">
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-indigo-50 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-700/40 text-xs text-indigo-600 dark:text-indigo-400 font-medium">
                <Search class="w-3 h-3" />
                "{{ activeFilter }}"
                <button @click="internalSearch = ''" class="ml-0.5 rounded-full hover:text-indigo-800 dark:hover:text-indigo-200 transition-colors">
                    <X class="w-3 h-3" />
                </button>
            </span>
            <span class="text-xs text-slate-400">{{ filteredTotal }} {{ $t('results') }}</span>
        </div>

        <div
            v-for="(result, rIdx) in editableResults"
            :key="rIdx"
            class="rounded-2xl border border-slate-200 dark:border-white/10 bg-white dark:bg-white/[0.02] overflow-hidden"
        >
            <div
                @click="toggleExpanded(rIdx)"
                class="flex flex-col sm:flex-row sm:items-center gap-4 px-4 sm:px-6 py-4 cursor-pointer hover:bg-slate-50 dark:hover:bg-white/[0.03] transition-colors"
            >
                <div class="flex items-center gap-3 flex-1 min-w-0">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"
                        :class="{
                            'bg-red-50 dark:bg-red-950/30': fileExtension(result.metadata?.fileName) === 'pdf',
                            'bg-emerald-50 dark:bg-emerald-950/30': ['xlsx','xls','csv'].includes(fileExtension(result.metadata?.fileName)),
                            'bg-indigo-50 dark:bg-indigo-950/30': !['pdf','xlsx','xls','csv'].includes(fileExtension(result.metadata?.fileName)),
                        }">
                        <FileText class="w-5 h-5"
                            :class="{
                                'text-red-500': fileExtension(result.metadata?.fileName) === 'pdf',
                                'text-emerald-500': ['xlsx','xls','csv'].includes(fileExtension(result.metadata?.fileName)),
                                'text-indigo-500': !['pdf','xlsx','xls','csv'].includes(fileExtension(result.metadata?.fileName)),
                            }" />
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-semibold text-slate-800 dark:text-slate-100 truncate">
                            {{ result.metadata?.fileName || `Documento ${rIdx + 1}` }}
                        </p>
                        <p class="text-xs text-slate-500 dark:text-slate-400 truncate">
                            {{ result.proveedor_extraido?.nombre || $t('Unknown provider') }}
                            · {{ result.productos.length }} {{ $t('products') }}
                        </p>
                    </div>
                    <button
                        v-if="previewUrl(result)"
                        @click="openPreview($event, result)"
                        class="shrink-0 flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/10 text-slate-500 dark:text-slate-400 text-xs font-medium hover:bg-slate-100 dark:hover:bg-white/10 hover:text-slate-700 dark:hover:text-slate-200 transition-colors"
                        :title="$t('View document')"
                    >
                        <ExternalLink class="w-3.5 h-3.5" />
                        <span class="hidden sm:inline">{{ $t('View') }}</span>
                    </button>
                </div>
                <div class="flex items-center gap-2 pl-12 sm:pl-0">
                    <button v-if="registeredProducts(result).length"
                        @click.stop="scrollToSection(rIdx, 'registered')"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-400 text-xs font-medium hover:bg-emerald-100 dark:hover:bg-emerald-950/50 transition-colors cursor-pointer">
                        <CheckCircle class="w-3 h-3" />
                        {{ registeredProducts(result).length }} {{ $t('matched') }}
                    </button>
                    <button v-if="newProducts(result).length"
                        @click.stop="scrollToSection(rIdx, 'new')"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-950/30 text-amber-700 dark:text-amber-400 text-xs font-medium hover:bg-amber-100 dark:hover:bg-amber-950/50 transition-colors cursor-pointer">
                        <AlertTriangle class="w-3 h-3" />
                        {{ newProducts(result).length }} {{ $t('new') }}
                    </button>
                    <ChevronUp v-if="result.expanded" class="w-4 h-4 text-slate-400 ml-1" />
                    <ChevronDown v-else class="w-4 h-4 text-slate-400 ml-1" />
                </div>
            </div>

            <div v-if="result.expanded">
                <div class="px-4 sm:px-6 py-4 border-t border-slate-100 dark:border-white/5 bg-slate-50/50 dark:bg-white/[0.01]">
                    <div class="flex items-center gap-2 mb-3">
                        <Building2 class="w-4 h-4 text-slate-500" />
                        <span class="text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase tracking-wider">
                            {{ $t('Supplier') }}
                        </span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        <div>
                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Name') }} *</label>
                            <input
                                v-model="result.proveedor_extraido.nombre"
                                :data-field="`r${rIdx}.prov.nombre`"
                                :class="fieldClass(`r${rIdx}.prov.nombre`, inputClass)"
                                @input="clearError(`r${rIdx}.prov.nombre`)"
                            />
                            <p v-if="hasError(`r${rIdx}.prov.nombre`)" class="text-[10px] text-red-500 mt-0.5">{{ $t('Supplier name is required') }}</p>
                        </div>
                        <div>
                            <label class="text-[11px] text-slate-400 mb-1 block">NIF</label>
                            <input v-model="result.proveedor_extraido.nif" :class="inputClass" />
                        </div>
                        <div>
                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Email') }}</label>
                            <input v-model="result.proveedor_extraido.email" :class="inputClass" />
                        </div>
                        <div>
                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Phone') }}</label>
                            <input v-model="result.proveedor_extraido.telefono" :class="inputClass" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Address') }}</label>
                            <input v-model="result.proveedor_extraido.direccion" :class="inputClass" />
                        </div>
                        <div>
                            <label class="text-[11px] text-slate-400 mb-1 block">Web</label>
                            <input v-model="result.proveedor_extraido.web" :class="inputClass" />
                        </div>
                        <div>
                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Contact') }}</label>
                            <input v-model="result.proveedor_extraido.contacto" :class="inputClass" />
                        </div>
                    </div>
                </div>

                <div v-if="registeredProducts(result).length" :id="`section-${rIdx}-registered`" class="border-t border-slate-100 dark:border-white/5">
                    <div class="px-4 sm:px-6 py-3 flex items-center gap-2 bg-emerald-50/50 dark:bg-emerald-950/10">
                        <CheckCircle class="w-4 h-4 text-emerald-500" />
                        <span class="text-xs font-semibold text-emerald-700 dark:text-emerald-400 uppercase tracking-wider">
                            {{ $t('Registered Materials') }} ({{ filteredRegistered(result).length }}<template v-if="activeFilter">/{{ registeredProducts(result).length }}</template>)
                        </span>
                    </div>

                    <div v-if="filteredRegistered(result).length" class="divide-y divide-slate-100 dark:divide-white/5">
                        <div
                            v-for="prod in filteredRegistered(result)"
                            :key="prod.index"
                            class="px-4 sm:px-6 py-4 hover:bg-slate-50/50 dark:hover:bg-white/[0.02] transition-colors group/row"
                        >
                            <div class="flex flex-col sm:flex-row gap-3 items-start">
                                <div class="flex-1 space-y-3 w-full min-w-0">
                                    <div v-if="prod.manual" class="flex items-center gap-2">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-bold uppercase tracking-wider bg-indigo-100 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400">
                                            <UserPen class="w-2.5 h-2.5" />
                                            {{ $t('Manual') }}
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2">
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Name') }} *</label>
                                            <input
                                                v-model="prod.nombre"
                                                :data-field="`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre`"
                                                :class="fieldClass(`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre`, inputClass)"
                                                @input="clearError(`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre`)"
                                            />
                                            <p v-if="hasError(`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre`)" class="text-[10px] text-red-500 mt-0.5">{{ $t('Required') }}</p>
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Model') }}</label>
                                            <input v-model="prod.modelo" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Reference') }}</label>
                                            <input v-model="prod.referencia" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Color') }}</label>
                                            <input v-model="prod.color" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Dimensions') }}</label>
                                            <input v-model="prod.dimensiones" :class="inputClass" />
                                        </div>
                                    </div>

                                    <div>
                                        <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Material description') }}</label>
                                        <input v-model="prod.descripcion_material" :class="inputClass" :placeholder="$t('Brief explanation of what this product is...')" />
                                    </div>

                                    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-12 gap-3 items-start lg:items-end">
                                        <div class="col-span-2 sm:col-span-2 lg:col-span-3 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Qty') }}</label>
                                            <div class="flex gap-1 w-full">
                                                <input v-model.number="prod.cantidad" type="number" step="0.01" class="flex-1 min-w-0 w-full h-8 px-2 text-sm text-right rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 outline-none tabular-nums" />
                                                <select v-model="prod.unidad" class="w-[4.5rem] sm:w-[5rem] shrink-0 min-w-0 h-8 px-1 text-xs rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 outline-none cursor-pointer">
                                                    <option v-for="u in unitOptions" :key="u" :value="u" class="bg-white dark:bg-slate-800">{{ u }}</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-span-1 sm:col-span-1 lg:col-span-1 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Disc') }} %</label>
                                            <input v-model.number="prod.descuento" type="number" step="0.01" :class="inputSmClass" />
                                        </div>
                                        <div class="col-span-1 sm:col-span-1 lg:col-span-2 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Price') }} €</label>
                                            <input v-model.number="prod.precio" type="number" step="0.01" :class="inputSmClass" />
                                        </div>

                                        <div class="col-span-2 sm:col-span-4 lg:col-span-6 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Catalog match') }}</label>

                                            <template v-if="prod.action === 'create'">
                                                <div class="flex flex-col gap-1.5 h-full justify-end">
                                                    <div class="flex items-center justify-between">
                                                        <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400 w-fit">
                                                            {{ $t('Crear Nuevo') }}
                                                        </span>
                                                        <button @click="revertToMatch(rIdx, globalIdx(rIdx, prod))" class="text-[10px] text-indigo-500 hover:text-indigo-600 dark:hover:text-indigo-400 font-medium hover:underline transition-all">
                                                            {{ $t('Cancelar y Enlazar') }}
                                                        </button>
                                                    </div>
                                                    <div class="relative" :data-field="`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre_propuesto`">
                                                        <Plus class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-amber-400 pointer-events-none" />
                                                        <input
                                                            type="text"
                                                            v-model="prod.nombre_propuesto"
                                                            :placeholder="prod.nombre || prod.descripcion_proveedor || $t('Nombre del nuevo material...')"
                                                            :class="hasError(`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre_propuesto`)
                                                                ? 'w-full min-w-0 h-8 pl-8 pr-3 text-xs rounded-lg border-2 border-red-400 dark:border-red-500 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-red-400/20 outline-none transition-all'
                                                                : 'w-full min-w-0 h-8 pl-8 pr-3 text-xs rounded-lg border-2 border-amber-200 dark:border-amber-700/40 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-amber-400/30 focus:border-amber-400 outline-none transition-all'"
                                                            @input="clearError(`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre_propuesto`)"
                                                        />
                                                    </div>
                                                </div>
                                            </template>

                                            <template v-else>
                                                <template v-if="!isEditingMatch(rIdx, globalIdx(rIdx, prod))">
                                                    <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-200 dark:border-emerald-800/30 min-h-[2rem]">
                                                        <CheckCircle class="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                                                        <span class="text-xs text-emerald-700 dark:text-emerald-300 flex-1 flex items-center gap-2 min-w-0">
                                                            <span class="truncate">{{ prod.selected_match_name || prod.coincidencias_catalogo?.[0]?.name || '—' }}</span>
                                                            <span v-if="prod.coincidencias_catalogo?.length > 1" class="shrink-0 inline-flex items-center justify-center px-1.5 py-0.5 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-700 dark:text-indigo-300 text-[9px] font-bold">
                                                                +{{ prod.coincidencias_catalogo.length - 1 }} {{ $t('opciones') }}
                                                            </span>
                                                        </span>
                                                        <button
                                                            @click.stop="startEditMatch(rIdx, globalIdx(rIdx, prod))"
                                                            class="shrink-0 p-1 rounded-md text-emerald-400 hover:text-indigo-500 hover:bg-indigo-50 dark:hover:bg-indigo-950/30 transition-colors"
                                                            :title="$t('Edit match')"
                                                        >
                                                            <Pencil class="w-3.5 h-3.5" />
                                                        </button>
                                                    </div>
                                                </template>

                                                <template v-else>
                                                    <div class="rounded-xl border border-indigo-200 dark:border-indigo-700/40 bg-indigo-50/40 dark:bg-indigo-950/10 p-3 space-y-2 relative z-10">
                                                        <p class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 uppercase tracking-wider flex items-center gap-1.5">
                                                            <Pencil class="w-3 h-3" />
                                                            {{ $t('Select the correct match') }}
                                                        </p>

                                                        <div v-if="prod.coincidencias_catalogo?.length" class="flex flex-col gap-1 max-h-40 overflow-y-auto pr-1">
                                                            <button
                                                                v-for="match in prod.coincidencias_catalogo"
                                                                :key="match.id"
                                                                @click="selectMatchFromSuggestions(rIdx, globalIdx(rIdx, prod), match)"
                                                                class="w-full text-left px-3 py-2 rounded-lg border-2 transition-all flex items-start gap-2.5 group/match"
                                                                :class="prod.selected_match === match.id
                                                                    ? 'border-emerald-400 dark:border-emerald-600 bg-emerald-50 dark:bg-emerald-950/30'
                                                                    : 'border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 hover:border-indigo-300 dark:hover:border-indigo-600/50 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20'"
                                                            >
                                                                <div class="shrink-0 mt-0.5 w-4 h-4 rounded-full border-2 flex items-center justify-center transition-colors"
                                                                    :class="prod.selected_match === match.id ? 'border-emerald-500 bg-emerald-500' : 'border-slate-300 dark:border-white/20 group-hover/match:border-indigo-400'">
                                                                    <div v-if="prod.selected_match === match.id" class="w-1.5 h-1.5 rounded-full bg-white"></div>
                                                                </div>
                                                                <div class="min-w-0 flex-1">
                                                                    <p class="text-xs font-medium text-slate-800 dark:text-slate-100 truncate" :class="prod.selected_match === match.id ? 'text-emerald-800 dark:text-emerald-200' : ''">
                                                                        {{ match.name }}{{ match.model ? ` (${match.model})` : '' }}
                                                                    </p>
                                                                    <p class="text-[11px] text-slate-400 dark:text-slate-500 truncate mt-0.5">
                                                                        {{ [match.color, match.dimensions, match.description].filter(Boolean).join(' · ') || `ID: ${match.id}` }}
                                                                    </p>
                                                                </div>
                                                                <CheckCircle v-if="prod.selected_match === match.id" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" />
                                                            </button>
                                                        </div>

                                                        <div class="relative pt-1">
                                                            <p class="text-[11px] text-slate-400 mb-1">{{ $t('Or search the catalog:') }}</p>
                                                            <div class="relative">
                                                                <Search class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-400 pointer-events-none" />
                                                                <input
                                                                    type="text"
                                                                    v-model="getSearchState(rIdx, globalIdx(rIdx, prod)).query"
                                                                    @input="onSearchInput(rIdx, globalIdx(rIdx, prod))"
                                                                    @focus="getSearchState(rIdx, globalIdx(rIdx, prod)).showDropdown = getSearchState(rIdx, globalIdx(rIdx, prod)).results.length > 0"
                                                                    @blur="closeDropdown(rIdx, globalIdx(rIdx, prod))"
                                                                    :placeholder="$t('Search materials...')"
                                                                    class="w-full min-w-0 h-8 pl-8 pr-8 text-xs rounded-lg border-2 border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-indigo-400/30 focus:border-indigo-400 outline-none transition-all"
                                                                />
                                                                <Loader2 v-if="getSearchState(rIdx, globalIdx(rIdx, prod)).isSearching" class="absolute right-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-indigo-400 animate-spin" />
                                                            </div>

                                                            <div v-if="getSearchState(rIdx, globalIdx(rIdx, prod)).showDropdown" class="absolute z-50 mt-1 w-full max-h-48 overflow-y-auto rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-800 shadow-xl">
                                                                <button v-for="mat in getSearchState(rIdx, globalIdx(rIdx, prod)).results" :key="mat.id" @mousedown.prevent="selectMaterial(rIdx, globalIdx(rIdx, prod), mat)" class="w-full text-left px-3 py-2.5 flex items-start gap-2.5 hover:bg-indigo-50 dark:hover:bg-indigo-950/20 transition-colors border-b border-slate-100 dark:border-white/5 last:border-0">
                                                                    <Package class="w-4 h-4 text-slate-400 shrink-0 mt-0.5" />
                                                                    <div class="min-w-0 flex-1">
                                                                        <p class="text-xs font-medium text-slate-700 dark:text-slate-200 truncate">{{ mat.name }} {{ mat.model ? `(${mat.model})` : '' }}</p>
                                                                        <p class="text-[11px] text-slate-400 dark:text-slate-500 truncate">{{ [mat.color, mat.dimensions, mat.description].filter(Boolean).join(' · ') || `ID: ${mat.id}` }}</p>
                                                                    </div>
                                                                </button>
                                                            </div>
                                                        </div>

                                                        <div class="mt-2 pt-2 border-t border-indigo-200/50 dark:border-indigo-700/30">
                                                            <button
                                                                @click.prevent="setAsNewMaterial(rIdx, globalIdx(rIdx, prod))"
                                                                class="w-full flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg border border-dashed border-indigo-300 dark:border-indigo-600/50 text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:bg-indigo-100 dark:hover:bg-indigo-900/40 transition-colors"
                                                            >
                                                                <Plus class="w-3 h-3" />
                                                                {{ $t('¿No está? Crear como material nuevo') }}
                                                            </button>
                                                        </div>

                                                        <div class="flex justify-end pt-1">
                                                            <button @click="cancelEditMatch(rIdx, globalIdx(rIdx, prod))" class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium text-slate-500 hover:text-slate-700 transition-colors">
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
                                    <button
                                        @click="confirmRemoveProduct(rIdx, globalIdx(rIdx, prod))"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 transition-colors sm:opacity-0 sm:group-hover/row:opacity-100"
                                        :title="$t('Remove')"
                                    >
                                        <Trash2 class="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-if="activeFilter && !filteredRegistered(result).length" class="px-6 py-4 text-center text-xs text-slate-400 dark:text-slate-500 italic">
                        {{ $t('No materials match the filter') }}
                    </div>
                </div>

                <div v-if="newProducts(result).length" :id="`section-${rIdx}-new`" class="border-t border-slate-100 dark:border-white/5">
                    <div class="px-4 sm:px-6 py-3 flex items-center gap-2 bg-amber-50/50 dark:bg-amber-950/10">
                        <AlertTriangle class="w-4 h-4 text-amber-500" />
                        <span class="text-xs font-semibold text-amber-700 dark:text-amber-400 uppercase tracking-wider">
                            {{ $t('New Materials Detected') }} ({{ filteredNew(result).length }}<template v-if="activeFilter">/{{ newProducts(result).length }}</template>)
                        </span>
                    </div>

                    <div v-if="filteredNew(result).length" class="divide-y divide-slate-100 dark:divide-white/5">
                        <div
                            v-for="prod in filteredNew(result)"
                            :key="prod.index"
                            class="px-4 sm:px-6 py-4 hover:bg-slate-50/50 dark:hover:bg-white/[0.02] transition-colors group/row"
                        >
                            <div class="flex flex-col sm:flex-row gap-3 items-start">
                                <div class="flex-1 space-y-3 w-full min-w-0">
                                    <div v-if="prod.manual" class="flex items-center gap-2">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-bold uppercase tracking-wider bg-indigo-100 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400">
                                            <UserPen class="w-2.5 h-2.5" />
                                            {{ $t('Manual') }}
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2">
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Name') }} *</label>
                                            <input
                                                v-model="prod.nombre"
                                                :data-field="`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre`"
                                                :class="fieldClass(`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre`, inputClass)"
                                                @input="clearError(`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre`)"
                                            />
                                            <p v-if="hasError(`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre`)" class="text-[10px] text-red-500 mt-0.5">{{ $t('Required') }}</p>
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Model') }}</label>
                                            <input v-model="prod.modelo" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Reference') }}</label>
                                            <input v-model="prod.referencia" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Color') }}</label>
                                            <input v-model="prod.color" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Dimensions') }}</label>
                                            <input v-model="prod.dimensiones" :class="inputClass" />
                                        </div>
                                    </div>

                                    <div>
                                        <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Material description') }}</label>
                                        <input v-model="prod.descripcion_material" :class="inputClass" :placeholder="$t('Brief explanation of what this product is...')" />
                                    </div>

                                    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-12 gap-3 items-start lg:items-end">
                                        <div class="col-span-2 sm:col-span-2 lg:col-span-3 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Qty') }}</label>
                                            <div class="flex gap-1 w-full">
                                                <input v-model.number="prod.cantidad" type="number" step="0.01" class="flex-1 min-w-0 w-full h-8 px-2 text-sm text-right rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 outline-none tabular-nums" />
                                                <select v-model="prod.unidad" class="w-[4.5rem] sm:w-[5rem] shrink-0 min-w-0 h-8 px-1 text-xs rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 outline-none cursor-pointer">
                                                    <option v-for="u in unitOptions" :key="u" :value="u" class="bg-white dark:bg-slate-800">{{ u }}</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-span-1 sm:col-span-1 lg:col-span-1 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Disc') }} %</label>
                                            <input v-model.number="prod.descuento" type="number" step="0.01" :class="inputSmClass" />
                                        </div>
                                        <div class="col-span-1 sm:col-span-1 lg:col-span-2 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Price') }} €</label>
                                            <input v-model.number="prod.precio" type="number" step="0.01" :class="inputSmClass" />
                                        </div>

                                        <div class="col-span-2 sm:col-span-4 lg:col-span-6 min-w-0">
                                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Action required') }}</label>

                                            <div v-if="prod.action === 'link' && prod.selected_match">
                                                <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-200 dark:border-emerald-800/30 min-h-[2rem]">
                                                    <Link2 class="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                                                    <span class="text-xs text-emerald-700 dark:text-emerald-300 truncate flex-1">
                                                        {{ prod.selected_match_name }}
                                                    </span>
                                                    <button
                                                        @click="clearLink(rIdx, globalIdx(rIdx, prod))"
                                                        class="shrink-0 p-0.5 rounded text-emerald-400 hover:text-red-500 transition-colors"
                                                        :title="$t('Remove link')"
                                                    >
                                                        <X class="w-3.5 h-3.5" />
                                                    </button>
                                                </div>
                                            </div>

                                            <div v-else class="flex flex-col sm:flex-row sm:items-center gap-2">
                                                <span class="shrink-0 text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400 w-fit">
                                                    {{ $t('No match') }}
                                                </span>
                                                <select
                                                    v-model="prod.action"
                                                    :class="hasError(`r${rIdx}.p${globalIdx(rIdx, prod)}.match`)
                                                        ? 'flex-1 w-full min-w-0 h-8 px-2 text-xs rounded-lg border-2 border-red-400 dark:border-red-500 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-red-400/20 outline-none cursor-pointer'
                                                        : 'flex-1 w-full min-w-0 h-8 px-2 text-xs rounded-lg border-2 border-amber-300 dark:border-amber-700/50 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-amber-400/30 outline-none cursor-pointer'"
                                                    @change="clearError(`r${rIdx}.p${globalIdx(rIdx, prod)}.match`)"
                                                >
                                                    <option value="create" class="bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200">{{ $t('Create New') }}</option>
                                                    <option value="search" class="bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200">{{ $t('Link to Existing') }}</option>
                                                </select>
                                            </div>
                                            <p v-if="hasError(`r${rIdx}.p${globalIdx(rIdx, prod)}.match`)" class="text-[10px] text-red-500 mt-0.5">{{ $t('You must select a material from the catalog') }}</p>
                                        </div>
                                    </div>

                                    <div v-if="prod.action === 'create' && !prod.selected_match">
                                        <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Catalog name') }}</label>
                                        <div class="relative"
                                            :data-field="`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre_propuesto`"
                                        >
                                            <Plus class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-amber-400 pointer-events-none" />
                                            <input
                                                type="text"
                                                v-model="prod.nombre_propuesto"
                                                :placeholder="prod.nombre || prod.descripcion_proveedor || $t('New material name...')"
                                                :class="hasError(`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre_propuesto`)
                                                    ? 'w-full min-w-0 h-8 pl-8 pr-3 text-xs rounded-lg border-2 border-red-400 dark:border-red-500 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-red-400/20 outline-none transition-all'
                                                    : 'w-full min-w-0 h-8 pl-8 pr-3 text-xs rounded-lg border-2 border-amber-200 dark:border-amber-700/40 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-amber-400/30 focus:border-amber-400 outline-none transition-all'"
                                                @input="clearError(`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre_propuesto`)"
                                            />
                                        </div>
                                        <p v-if="hasError(`r${rIdx}.p${globalIdx(rIdx, prod)}.nombre_propuesto`)" class="mt-0.5 text-[10px] text-red-500">{{ $t('A name is required to create a new material') }}</p>
                                        <p v-else class="mt-1 text-[11px] text-slate-400 dark:text-slate-500">
                                            {{ $t('Leave empty to use the description as name') }}
                                        </p>
                                    </div>

                                    <div v-if="prod.action === 'search' && !prod.selected_match" class="relative">
                                        <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Search in catalog') }}</label>
                                        <div class="relative">
                                            <Search class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-amber-400 pointer-events-none" />
                                            <input
                                                type="text"
                                                v-model="getSearchState(rIdx, globalIdx(rIdx, prod)).query"
                                                @input="onSearchInput(rIdx, globalIdx(rIdx, prod))"
                                                @focus="getSearchState(rIdx, globalIdx(rIdx, prod)).showDropdown = getSearchState(rIdx, globalIdx(rIdx, prod)).results.length > 0"
                                                @blur="closeDropdown(rIdx, globalIdx(rIdx, prod))"
                                                :placeholder="$t('Search materials...')"
                                                class="w-full min-w-0 h-8 pl-8 pr-8 text-xs rounded-lg border-2 border-amber-200 dark:border-amber-700/40 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-amber-400/30 focus:border-amber-400 outline-none transition-all"
                                            />
                                            <Loader2
                                                v-if="getSearchState(rIdx, globalIdx(rIdx, prod)).isSearching"
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-amber-400 animate-spin"
                                            />
                                        </div>
                                        <div
                                            v-if="getSearchState(rIdx, globalIdx(rIdx, prod)).showDropdown"
                                            class="absolute z-50 mt-1 w-full max-h-48 overflow-y-auto rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-800 shadow-xl shadow-slate-200/50 dark:shadow-black/30"
                                        >
                                            <button
                                                v-for="mat in getSearchState(rIdx, globalIdx(rIdx, prod)).results"
                                                :key="mat.id"
                                                @mousedown.prevent="selectMaterial(rIdx, globalIdx(rIdx, prod), mat)"
                                                class="w-full text-left px-3 py-2.5 flex items-start gap-2.5 hover:bg-amber-50 dark:hover:bg-amber-950/20 transition-colors border-b border-slate-100 dark:border-white/5 last:border-0"
                                            >
                                                <Package class="w-4 h-4 text-slate-400 shrink-0 mt-0.5" />
                                                <div class="min-w-0 flex-1">
                                                    <p class="text-xs font-medium text-slate-700 dark:text-slate-200 truncate">
                                                        {{ mat.name }} {{ mat.model ? `(${mat.model})` : '' }}
                                                    </p>
                                                    <p class="text-[11px] text-slate-400 dark:text-slate-500 truncate">
                                                        {{ [mat.color, mat.dimensions, mat.description].filter(Boolean).join(' · ') || `ID: ${mat.id}` }}
                                                    </p>
                                                </div>
                                            </button>
                                        </div>
                                        <p
                                            v-if="!getSearchState(rIdx, globalIdx(rIdx, prod)).showDropdown
                                                && !getSearchState(rIdx, globalIdx(rIdx, prod)).isSearching
                                                && getSearchState(rIdx, globalIdx(rIdx, prod)).query.length === 0"
                                            class="mt-1 text-[11px] text-slate-400 dark:text-slate-500"
                                        >
                                            {{ $t('Type at least 2 characters to search') }}
                                        </p>
                                    </div>
                                </div>
                                <div class="flex sm:flex-col justify-end w-full sm:w-auto mt-2 sm:mt-5">
                                    <button
                                        @click="confirmRemoveProduct(rIdx, globalIdx(rIdx, prod))"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 transition-colors sm:opacity-0 sm:group-hover/row:opacity-100"
                                        :title="$t('Remove')"
                                    >
                                        <Trash2 class="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-if="activeFilter && !filteredNew(result).length" class="px-6 py-4 text-center text-xs text-slate-400 dark:text-slate-500 italic">
                        {{ $t('No materials match the filter') }}
                    </div>

                    <div class="px-4 sm:px-6 py-3 border-t border-slate-100 dark:border-white/5">
                        <button
                            @click="addProduct(rIdx)"
                            class="flex items-center gap-2 px-4 py-2 rounded-xl border border-dashed border-slate-300 dark:border-white/15 text-xs text-slate-500 dark:text-slate-400 hover:text-indigo-500 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-500/40 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20 transition-colors"
                        >
                            <Plus class="w-3.5 h-3.5" />
                            {{ $t('Add material manually') }}
                        </button>
                    </div>
                </div>

                <div v-if="!newProducts(result).length" class="border-t border-slate-100 dark:border-white/5">
                    <div class="px-4 sm:px-6 py-3">
                        <button
                            @click="addProduct(rIdx)"
                            class="flex items-center gap-2 px-4 py-2 rounded-xl border border-dashed border-slate-300 dark:border-white/15 text-xs text-slate-500 dark:text-slate-400 hover:text-indigo-500 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-500/40 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20 transition-colors"
                        >
                            <Plus class="w-3.5 h-3.5" />
                            {{ $t('Add material manually') }}
                        </button>
                    </div>
                </div>

                <div v-if="!result.productos.length"
                    class="px-4 sm:px-6 py-8 text-center border-t border-slate-100 dark:border-white/5">
                    <Package class="w-8 h-8 text-slate-300 dark:text-slate-600 mx-auto mb-2" />
                    <p class="text-sm text-slate-400 mb-3">{{ $t('No products were extracted from this document.') }}</p>
                    <button
                        @click="addProduct(rIdx)"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-dashed border-slate-300 dark:border-white/15 text-xs text-slate-500 dark:text-slate-400 hover:text-indigo-500 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-500/40 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20 transition-colors"
                    >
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
            @confirm="executeRemoveProduct"
        />
    </div>
</template>
