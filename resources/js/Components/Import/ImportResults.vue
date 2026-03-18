<script setup>
import { ref, computed } from 'vue';
import {
    CheckCircle, AlertTriangle, Building2, FileText, ChevronDown, ChevronUp,
    Save, Search, X, Package, Pencil, Plus, Trash2,
} from 'lucide-vue-next';

const props = defineProps({
    results: { type: Array, default: () => [] },
    sessionId: { type: String, required: true },
});

const emit = defineEmits(['save']);

const editableResults = ref(
    props.results.map(r => ({
        ...r,
        expanded: true,
        proveedor_extraido: { ...r.proveedor_extraido },
        productos: r.productos.map(p => ({
            ...p,
            action: p.tiene_match ? 'link' : 'create',
            selected_match: p.coincidencias_catalogo?.[0]?.id || null,
            selected_match_name: p.coincidencias_catalogo?.[0]?.name || null,
        })),
    }))
);

const registeredProducts = (result) =>
    result.productos.filter(p => p.tiene_match);

const newProducts = (result) =>
    result.productos.filter(p => !p.tiene_match);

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
        descripcion: '',
        keyword: '',
        precio: 0,
        unidad: 'ud',
        cantidad: 1,
        descuento: 0,
        coincidencias_catalogo: [],
        tiene_match: false,
        action: 'create',
        selected_match: null,
        selected_match_name: null,
        manual: true,
    });
};

const removeProduct = (rIdx, pIdx) => {
    editableResults.value[rIdx].productos.splice(pIdx, 1);
};

const isSaving = ref(false);

const handleSave = async () => {
    isSaving.value = true;
    emit('save', editableResults.value);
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

const inputClass = 'w-full h-8 px-2.5 text-sm rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-400/60 outline-none transition-all';
const inputSmClass = 'w-full h-8 px-2 text-sm text-right rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 outline-none transition-all tabular-nums';
</script>

<template>
    <div class="space-y-6">

        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-xl font-bold text-slate-800 dark:text-slate-100">
                    {{ $t('Review Import Results') }}
                </h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    {{ totalProducts }} {{ $t('products') }} ·
                    <span class="text-emerald-600 dark:text-emerald-400">{{ totalMatched }} {{ $t('matched') }}</span> ·
                    <span class="text-amber-600 dark:text-amber-400">{{ totalNew }} {{ $t('new') }}</span>
                </p>
            </div>
            <button
                @click="handleSave"
                :disabled="isSaving"
                class="flex items-center gap-2 px-5 h-11 rounded-xl bg-indigo-600 text-white text-sm font-semibold shadow-sm hover:bg-indigo-700 transition-all active:scale-[0.98] disabled:opacity-50"
            >
                <Save class="w-4 h-4" />
                {{ $t('Save Import') }}
            </button>
        </div>

        <div
            v-for="(result, rIdx) in editableResults"
            :key="rIdx"
            class="rounded-2xl border border-slate-200 dark:border-white/10 bg-white dark:bg-white/[0.02] overflow-hidden"
        >

            <div
                @click="toggleExpanded(rIdx)"
                class="flex items-center gap-4 px-6 py-4 cursor-pointer hover:bg-slate-50 dark:hover:bg-white/[0.03] transition-colors"
            >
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
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        {{ result.proveedor_extraido?.nombre || $t('Unknown provider') }}
                        · {{ result.productos.length }} {{ $t('products') }}
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <span v-if="registeredProducts(result).length"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-400 text-xs font-medium">
                        <CheckCircle class="w-3 h-3" />
                        {{ registeredProducts(result).length }}
                    </span>
                    <span v-if="newProducts(result).length"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-950/30 text-amber-700 dark:text-amber-400 text-xs font-medium">
                        <AlertTriangle class="w-3 h-3" />
                        {{ newProducts(result).length }}
                    </span>
                    <ChevronUp v-if="result.expanded" class="w-4 h-4 text-slate-400" />
                    <ChevronDown v-else class="w-4 h-4 text-slate-400" />
                </div>
            </div>

            <div v-if="result.expanded">

                <div class="px-6 py-4 border-t border-slate-100 dark:border-white/5 bg-slate-50/50 dark:bg-white/[0.01]">
                    <div class="flex items-center gap-2 mb-3">
                        <Building2 class="w-4 h-4 text-slate-500" />
                        <span class="text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase tracking-wider">
                            {{ $t('Supplier') }}
                        </span>
                    </div>

                    <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                        <div>
                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Name') }}</label>
                            <input v-model="result.proveedor_extraido.nombre" :class="inputClass" />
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
                        <div class="col-span-2">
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

                <div v-if="registeredProducts(result).length" class="border-t border-slate-100 dark:border-white/5">
                    <div class="px-6 py-3 flex items-center gap-2 bg-emerald-50/50 dark:bg-emerald-950/10">
                        <CheckCircle class="w-4 h-4 text-emerald-500" />
                        <span class="text-xs font-semibold text-emerald-700 dark:text-emerald-400 uppercase tracking-wider">
                            {{ $t('Registered Materials') }} ({{ registeredProducts(result).length }})
                        </span>
                    </div>

                    <div class="divide-y divide-slate-100 dark:divide-white/5">
                        <div
                            v-for="prod in registeredProducts(result)"
                            :key="prod.index"
                            class="px-6 py-4 hover:bg-slate-50/50 dark:hover:bg-white/[0.02] transition-colors group/row"
                        >
                            <div class="flex gap-3 items-start">
                                <div class="flex-1 grid grid-cols-12 gap-3 items-start">

                                <div class="col-span-5">
                                    <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Description') }}</label>
                                    <input v-model="prod.descripcion" :class="inputClass" />
                                    <div class="grid grid-cols-3 gap-2 mt-2">
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Reference') }}</label>
                                            <input v-model="prod.referencia" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Unit') }}</label>
                                            <input v-model="prod.unidad" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Keyword') }}</label>
                                            <input v-model="prod.keyword" :class="inputClass" />
                                        </div>
                                    </div>
                                </div>

                                <div class="col-span-3">
                                    <div class="grid grid-cols-3 gap-2">
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Qty') }}</label>
                                            <input v-model.number="prod.cantidad" type="number" step="0.01" :class="inputSmClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Disc') }} %</label>
                                            <input v-model.number="prod.descuento" type="number" step="0.01" :class="inputSmClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Price') }} €</label>
                                            <input v-model.number="prod.precio" type="number" step="0.01" :class="inputSmClass" />
                                        </div>
                                    </div>
                                </div>

                                <div class="col-span-4">
                                    <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Catalog match') }}</label>
                                    <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-200 dark:border-emerald-800/30 min-h-[2rem]">
                                        <CheckCircle class="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                                        <span class="text-xs text-emerald-700 dark:text-emerald-300 truncate">
                                            {{ prod.selected_match_name || prod.coincidencias_catalogo?.[0]?.name || '—' }}
                                        </span>
                                    </div>
                                    <div v-if="prod.coincidencias_catalogo?.length > 1" class="mt-1.5">
                                        <select
                                            :value="prod.selected_match"
                                            @change="relinkProduct(rIdx, globalIdx(rIdx, prod), parseInt($event.target.value), $event.target.options[$event.target.selectedIndex].text)"
                                            class="w-full h-7 px-2 text-xs rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 outline-none"
                                        >
                                            <option v-for="match in prod.coincidencias_catalogo" :key="match.id" :value="match.id">
                                                {{ match.name }} {{ match.model ? `(${match.model})` : '' }}
                                            </option>
                                        </select>
                                    </div>
                                </div>
                                </div>
                                <button
                                    @click="removeProduct(rIdx, globalIdx(rIdx, prod))"
                                    class="shrink-0 mt-5 p-1.5 rounded-lg text-slate-300 dark:text-slate-600 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 transition-colors opacity-0 group-hover/row:opacity-100"
                                    :title="$t('Remove')"
                                >
                                    <Trash2 class="w-4 h-4" />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="newProducts(result).length" class="border-t border-slate-100 dark:border-white/5">
                    <div class="px-6 py-3 flex items-center gap-2 bg-amber-50/50 dark:bg-amber-950/10">
                        <AlertTriangle class="w-4 h-4 text-amber-500" />
                        <span class="text-xs font-semibold text-amber-700 dark:text-amber-400 uppercase tracking-wider">
                            {{ $t('New Materials Detected') }} ({{ newProducts(result).length }})
                        </span>
                    </div>

                    <div class="divide-y divide-slate-100 dark:divide-white/5">
                        <div
                            v-for="prod in newProducts(result)"
                            :key="prod.index"
                            class="px-6 py-4 hover:bg-slate-50/50 dark:hover:bg-white/[0.02] transition-colors group/row"
                        >
                            <div class="flex gap-3 items-start">
                                <div class="flex-1 grid grid-cols-12 gap-3 items-start">

                                <div class="col-span-5">
                                    <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Description') }}</label>
                                    <input v-model="prod.descripcion" :class="inputClass" />
                                    <div class="grid grid-cols-3 gap-2 mt-2">
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Reference') }}</label>
                                            <input v-model="prod.referencia" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Unit') }}</label>
                                            <input v-model="prod.unidad" :class="inputClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Keyword') }}</label>
                                            <input v-model="prod.keyword" :class="inputClass" />
                                        </div>
                                    </div>
                                </div>

                                <div class="col-span-3">
                                    <div class="grid grid-cols-3 gap-2">
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Qty') }}</label>
                                            <input v-model.number="prod.cantidad" type="number" step="0.01" :class="inputSmClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Disc') }} %</label>
                                            <input v-model.number="prod.descuento" type="number" step="0.01" :class="inputSmClass" />
                                        </div>
                                        <div>
                                            <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Price') }} €</label>
                                            <input v-model.number="prod.precio" type="number" step="0.01" :class="inputSmClass" />
                                        </div>
                                    </div>
                                </div>

                                <div class="col-span-4">
                                    <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Action required') }}</label>
                                    <div class="flex items-center gap-2">
                                        <span class="shrink-0 text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400">
                                            {{ $t('No match') }}
                                        </span>
                                        <select
                                            v-model="prod.action"
                                            class="flex-1 h-8 px-2 text-xs rounded-lg border-2 border-amber-300 dark:border-amber-700/50 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-amber-400/30 outline-none cursor-pointer"
                                        >
                                            <option value="ignore">{{ $t('-- Ignore --') }}</option>
                                            <option value="create">{{ $t('Create New') }}</option>
                                        </select>
                                    </div>
                                </div>

                                </div>
                                <button
                                    @click="removeProduct(rIdx, globalIdx(rIdx, prod))"
                                    class="shrink-0 mt-5 p-1.5 rounded-lg text-slate-300 dark:text-slate-600 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 transition-colors opacity-0 group-hover/row:opacity-100"
                                    :title="$t('Remove')"
                                >
                                    <Trash2 class="w-4 h-4" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="px-6 py-3 border-t border-slate-100 dark:border-white/5">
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
                    <div class="px-6 py-3">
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
                    class="px-6 py-8 text-center border-t border-slate-100 dark:border-white/5">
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
    </div>
</template>
