<script setup>
import { computed, inject } from 'vue';
import { inputClass, inputSmClass, unitOptions } from '@/Composables/useImportResults';
import {
    CheckCircle, Plus, Trash2, Link2, Loader2, UserPen,
    Pencil, Search, Package, X,
} from 'lucide-vue-next';

const props = defineProps({
    mat: { type: Object, required: true },
    rIdx: { type: Number, required: true },
    mIdx: { type: Number, required: true },
    variant: { type: String, default: 'registered' },
    rowIndex: { type: Number, default: 0 },
});

const emit = defineEmits(['remove']);

const { hasError, fieldClass, clearError } = inject('importValidation');
const {
    getSearchState, onSearchInput, selectMaterial, closeDropdown,
    isEditingMatch, startEditMatch, cancelEditMatch,
    selectMatchFromSuggestions, setAsNewMaterial, revertToMatch, clearLink,
} = inject('importActions');

const nameKey = computed(() => `r${props.rIdx}.m${props.mIdx}.name`);
const matchKey = computed(() => `r${props.rIdx}.m${props.mIdx}.match`);
const proposedNameKey = computed(() => `r${props.rIdx}.m${props.mIdx}.proposed_name`);
const searchState = computed(() => getSearchState(props.rIdx, props.mIdx));
const isEditing = computed(() => isEditingMatch(props.rIdx, props.mIdx));

const isRegistered = props.variant === 'registered';
</script>

<template>
    <div :class="[
        rowIndex % 2 === 0
            ? 'bg-slate-50 dark:bg-transparent'
            : isRegistered
                ? 'bg-emerald-100/40 dark:bg-white/[0.05]'
                : 'bg-amber-100/40 dark:bg-white/[0.05]',
        isRegistered
            ? 'hover:bg-indigo-100/50 dark:hover:bg-indigo-950/10'
            : 'hover:bg-amber-100/60 dark:hover:bg-amber-950/10',
        'px-4 sm:px-6 py-4 transition-colors group/row'
    ]">
        <div class="flex flex-col sm:flex-row gap-3 items-start">
            <div class="flex-1 space-y-3 w-full min-w-0">

                <div v-if="mat.manual" class="flex items-center gap-2">
                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-bold uppercase tracking-wider bg-indigo-100 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400">
                        <UserPen class="w-2.5 h-2.5" />
                        {{ $t('Manual') }}
                    </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2">
                    <div>
                        <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Name') }} *</label>
                        <input v-model="mat.name"
                            :data-field="nameKey"
                            :class="fieldClass(nameKey, inputClass)"
                            @input="clearError(nameKey)" />
                        <p v-if="hasError(nameKey)" class="text-[10px] text-red-500 mt-0.5">{{ $t('Required') }}</p>
                    </div>
                    <div>
                        <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Model') }}</label>
                        <input v-model="mat.model" :class="inputClass" />
                    </div>
                    <div>
                        <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Reference') }}</label>
                        <input v-model="mat.reference" :class="inputClass" />
                    </div>
                    <div>
                        <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Color') }}</label>
                        <input v-model="mat.color" :class="inputClass" />
                    </div>
                    <div>
                        <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Dimensions') }}</label>
                        <input v-model="mat.dimensions" :class="inputClass" />
                    </div>
                </div>

                <div>
                    <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Material description') }}</label>
                    <input v-model="mat.material_description" :class="inputClass"
                        :placeholder="$t('Brief explanation of what this material is...')" />
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-12 gap-3 items-start lg:items-end">
                    <div class="col-span-2 sm:col-span-2 lg:col-span-3 min-w-0">
                        <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Qty') }}</label>
                        <div class="flex gap-1 w-full">
                            <input v-model.number="mat.quantity" type="number" step="0.01"
                                class="flex-1 min-w-0 w-full h-8 px-2 text-sm text-right rounded-lg border border-slate-300 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 outline-none tabular-nums" />
                            <select v-model="mat.unit"
                                class="w-[4.5rem] sm:w-[5rem] shrink-0 min-w-0 h-8 px-1 text-xs rounded-lg border border-slate-300 dark:border-white/10 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 outline-none cursor-pointer">
                                <option v-for="u in unitOptions" :key="u" :value="u" class="bg-white dark:bg-slate-800">{{ u }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-span-1 sm:col-span-1 lg:col-span-1 min-w-0">
                        <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Disc') }} %</label>
                        <input v-model.number="mat.discount" type="number" step="0.01" :class="inputSmClass" />
                    </div>
                    <div class="col-span-1 sm:col-span-1 lg:col-span-2 min-w-0">
                        <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Price') }} €</label>
                        <input v-model.number="mat.price" type="number" step="0.01" :class="inputSmClass" />
                    </div>

                    <div class="col-span-2 sm:col-span-4 lg:col-span-6 min-w-0">

                        <!-- REGISTERED VARIANT: Catalog match -->
                        <template v-if="isRegistered">
                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Catalog match') }}</label>

                            <template v-if="mat.action === 'create'">
                                <div class="flex flex-col gap-1.5 h-full justify-end">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400 w-fit">
                                            {{ $t('Create New') }}
                                        </span>
                                        <button @click="revertToMatch(rIdx, mIdx)"
                                            class="text-[10px] text-indigo-500 hover:text-indigo-600 dark:hover:text-indigo-400 font-medium hover:underline transition-all cursor-pointer">
                                            {{ $t('Cancel and Link') }}
                                        </button>
                                    </div>
                                    <div class="relative" :data-field="proposedNameKey">
                                        <Plus class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-amber-400 pointer-events-none" />
                                        <input type="text" v-model="mat.proposed_name"
                                            :placeholder="mat.name || mat.provider_description || $t('New material name...')"
                                            :class="hasError(proposedNameKey)
                                                ? 'w-full min-w-0 h-8 pl-8 pr-3 text-xs rounded-lg border-2 border-red-400 dark:border-red-500 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-red-400/20 outline-none transition-all'
                                                : 'w-full min-w-0 h-8 pl-8 pr-3 text-xs rounded-lg border-2 border-amber-300 dark:border-amber-700/40 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-amber-400/30 focus:border-amber-400 outline-none transition-all'"
                                            @input="clearError(proposedNameKey)" />
                                    </div>
                                </div>
                            </template>

                            <template v-else>
                                <template v-if="!isEditing">
                                    <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-emerald-100/70 dark:bg-emerald-950/20 border border-emerald-300 dark:border-emerald-800/30 min-h-[2rem]">
                                        <CheckCircle class="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                                        <span class="text-xs text-emerald-700 dark:text-emerald-300 flex-1 flex items-center gap-2 min-w-0">
                                            <span class="truncate">{{ mat.selected_match_name || mat.catalog_matches?.[0]?.name || '—' }}</span>
                                            <span v-if="mat.catalog_matches?.length > 1"
                                                class="shrink-0 inline-flex items-center justify-center px-1.5 py-0.5 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-700 dark:text-indigo-300 text-[9px] font-bold">
                                                +{{ mat.catalog_matches.length - 1 }} {{ $t('options') }}
                                            </span>
                                        </span>
                                        <button @click.stop="startEditMatch(rIdx, mIdx)"
                                            class="shrink-0 p-1 rounded-md text-emerald-400 hover:text-indigo-500 hover:bg-indigo-50 dark:hover:bg-indigo-950/30 transition-colors cursor-pointer"
                                            :title="$t('Edit match')">
                                            <Pencil class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </template>

                                <template v-else>
                                    <div class="rounded-xl border border-indigo-300 dark:border-indigo-700/40 bg-indigo-50 dark:bg-indigo-950/10 p-3 space-y-2 relative z-10">
                                        <p class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 uppercase tracking-wider flex items-center gap-1.5">
                                            <Pencil class="w-3 h-3" />
                                            {{ $t('Select the correct match') }}
                                        </p>

                                        <div v-if="mat.catalog_matches?.length"
                                            class="flex flex-col gap-1 max-h-40 overflow-y-auto pr-1">
                                            <button v-for="match in mat.catalog_matches" :key="match.id"
                                                @click="selectMatchFromSuggestions(rIdx, mIdx, match)"
                                                class="w-full text-left px-3 py-2 rounded-lg border-2 transition-all flex items-start gap-2.5 group/match cursor-pointer"
                                                :class="mat.selected_match === match.id
                                                    ? 'border-emerald-400 dark:border-emerald-600 bg-emerald-50 dark:bg-emerald-950/30'
                                                    : 'border-slate-300 dark:border-white/10 bg-white dark:bg-white/5 hover:border-indigo-300 dark:hover:border-indigo-600/50 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20'">
                                                <div class="shrink-0 mt-0.5 w-4 h-4 rounded-full border-2 flex items-center justify-center transition-colors"
                                                    :class="mat.selected_match === match.id ? 'border-emerald-500 bg-emerald-500' : 'border-slate-400 dark:border-white/20 group-hover/match:border-indigo-400'">
                                                    <div v-if="mat.selected_match === match.id" class="w-1.5 h-1.5 rounded-full bg-white"></div>
                                                </div>
                                                <div class="min-w-0 flex-1">
                                                    <p class="text-xs font-medium text-slate-800 dark:text-slate-100 truncate"
                                                        :class="mat.selected_match === match.id ? 'text-emerald-800 dark:text-emerald-200' : ''">
                                                        {{ match.name }}{{ match.model ? ` (${match.model})` : '' }}
                                                    </p>
                                                    <p class="text-[11px] text-slate-400 dark:text-slate-500 truncate mt-0.5">
                                                        {{ [match.color, match.dimensions, match.description].filter(Boolean).join(' · ') || `ID: ${match.id}` }}
                                                    </p>
                                                </div>
                                                <CheckCircle v-if="mat.selected_match === match.id" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" />
                                            </button>
                                        </div>

                                        <div class="relative pt-1">
                                            <p class="text-[11px] text-slate-400 mb-1">{{ $t('Or search the catalog:') }}</p>
                                            <div class="relative">
                                                <Search class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-400 pointer-events-none" />
                                                <input type="text"
                                                    v-model="searchState.query"
                                                    @input="onSearchInput(rIdx, mIdx)"
                                                    @focus="searchState.showDropdown = searchState.results.length > 0"
                                                    @blur="closeDropdown(rIdx, mIdx)"
                                                    :placeholder="$t('Search materials...')"
                                                    class="w-full min-w-0 h-8 pl-8 pr-8 text-xs rounded-lg border-2 border-slate-300 dark:border-white/10 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-indigo-400/30 focus:border-indigo-400 outline-none transition-all" />
                                                <Loader2 v-if="searchState.isSearching"
                                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-indigo-400 animate-spin" />
                                            </div>

                                            <div v-if="searchState.showDropdown"
                                                class="absolute z-50 mt-1 w-full max-h-48 overflow-y-auto rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-800 shadow-xl shadow-slate-300/40 dark:shadow-black/30">
                                                <button v-for="searchMat in searchState.results" :key="searchMat.id"
                                                    @mousedown.prevent="selectMaterial(rIdx, mIdx, searchMat)"
                                                    class="w-full text-left px-3 py-2.5 flex items-start gap-2.5 hover:bg-indigo-50 dark:hover:bg-indigo-950/20 transition-colors border-b border-slate-200 dark:border-white/5 last:border-0 cursor-pointer">
                                                    <Package class="w-4 h-4 text-slate-400 shrink-0 mt-0.5" />
                                                    <div class="min-w-0 flex-1">
                                                        <p class="text-xs font-medium text-slate-700 dark:text-slate-200 truncate">
                                                            {{ searchMat.name }} {{ searchMat.model ? `(${searchMat.model})` : '' }}</p>
                                                        <p class="text-[11px] text-slate-400 dark:text-slate-500 truncate">
                                                            {{ [searchMat.color, searchMat.dimensions, searchMat.description].filter(Boolean).join('· ') || `ID: ${searchMat.id}` }}</p>
                                                    </div>
                                                </button>
                                                <div v-if="!searchState.results.length && !searchState.isSearching"
                                                    class="px-3 py-3 text-center text-[11px] text-slate-400 dark:text-slate-500 italic">
                                                    {{ $t('No materials found') }}
                                                </div>
                                            </div>
                                        </div>

                                        <div class="mt-2 pt-2 border-t border-indigo-200/50 dark:border-indigo-700/30">
                                            <button @click.prevent="setAsNewMaterial(rIdx, mIdx)"
                                                class="w-full flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg border border-dashed border-indigo-300 dark:border-indigo-600/50 text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:bg-indigo-100 dark:hover:bg-indigo-900/40 transition-colors cursor-pointer">
                                                <Plus class="w-3 h-3" />
                                                {{ $t('Not there? Create as new material') }}
                                            </button>
                                        </div>

                                        <div class="flex justify-end pt-1">
                                            <button @click="cancelEditMatch(rIdx, mIdx)"
                                                class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium text-slate-500 hover:text-slate-700 transition-colors cursor-pointer">
                                                <X class="w-3.5 h-3.5" />
                                                {{ $t('Cancel') }}
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </template>
                        </template>

                        <!-- NEW VARIANT: Action required -->
                        <template v-else>
                            <label class="text-[11px] text-slate-400 mb-1 block truncate">{{ $t('Action required') }}</label>

                            <div v-if="mat.action === 'link' && mat.selected_match">
                                <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-emerald-100/70 dark:bg-emerald-950/20 border border-emerald-300 dark:border-emerald-800/30 min-h-[2rem]">
                                    <Link2 class="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                                    <span class="text-xs text-emerald-700 dark:text-emerald-300 truncate flex-1">
                                        {{ mat.selected_match_name }}
                                    </span>
                                    <button @click="clearLink(rIdx, mIdx)"
                                        class="shrink-0 p-0.5 rounded text-emerald-400 hover:text-red-500 transition-colors cursor-pointer"
                                        :title="$t('Remove link')">
                                        <X class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </div>

                            <div v-else class="flex flex-col sm:flex-row sm:items-center gap-2">
                                <span class="shrink-0 text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400 w-fit">
                                    {{ $t('No match') }}
                                </span>
                                <select v-model="mat.action"
                                    :class="hasError(matchKey)
                                        ? 'flex-1 w-full min-w-0 h-8 px-2 text-xs rounded-lg border-2 border-red-400 dark:border-red-500 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-red-400/20 outline-none cursor-pointer'
                                        : 'flex-1 w-full min-w-0 h-8 px-2 text-xs rounded-lg border-2 border-amber-300 dark:border-amber-700/50 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-amber-400/30 outline-none cursor-pointer'"
                                    @change="clearError(matchKey)">
                                    <option value="create" class="bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200">{{ $t('Create New') }}</option>
                                    <option value="search" class="bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200">{{ $t('Link to Existing') }}</option>
                                </select>
                            </div>
                            <p v-if="hasError(matchKey)" class="text-[10px] text-red-500 mt-0.5">{{ $t('You must select a material from the catalog') }}</p>
                        </template>

                    </div>
                </div>

                <!-- NEW VARIANT only: create name input -->
                <div v-if="!isRegistered && mat.action === 'create' && !mat.selected_match">
                    <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Catalog name') }}</label>
                    <div class="relative" :data-field="proposedNameKey">
                        <Plus class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-amber-400 pointer-events-none" />
                        <input type="text" v-model="mat.proposed_name"
                            :placeholder="mat.name || mat.provider_description || $t('New material name...')"
                            :class="hasError(proposedNameKey)
                                ? 'w-full min-w-0 h-8 pl-8 pr-3 text-xs rounded-lg border-2 border-red-400 dark:border-red-500 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-red-400/20 outline-none transition-all'
                                : 'w-full min-w-0 h-8 pl-8 pr-3 text-xs rounded-lg border-2 border-amber-300 dark:border-amber-700/40 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-amber-400/30 focus:border-amber-400 outline-none transition-all'"
                            @input="clearError(proposedNameKey)" />
                    </div>
                    <p v-if="hasError(proposedNameKey)" class="mt-0.5 text-[10px] text-red-500">{{ $t('A name is required to create a new material') }}</p>
                    <p v-else class="mt-1 text-[11px] text-slate-400 dark:text-slate-500">{{ $t('Leave empty to use the description as name') }}</p>
                </div>

                <!-- NEW VARIANT only: search in catalog -->
                <div v-if="!isRegistered && mat.action === 'search' && !mat.selected_match" class="relative">
                    <label class="text-[11px] text-slate-400 mb-1 block">{{ $t('Search in catalog') }}</label>
                    <div class="relative">
                        <Search class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-amber-400 pointer-events-none" />
                        <input type="text"
                            v-model="searchState.query"
                            @input="onSearchInput(rIdx, mIdx)"
                            @focus="searchState.showDropdown = searchState.results.length > 0"
                            @blur="closeDropdown(rIdx, mIdx)"
                            :placeholder="$t('Search materials...')"
                            class="w-full min-w-0 h-8 pl-8 pr-8 text-xs rounded-lg border-2 border-amber-300 dark:border-amber-700/40 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-amber-400/30 focus:border-amber-400 outline-none transition-all" />
                        <Loader2 v-if="searchState.isSearching"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-amber-400 animate-spin" />
                    </div>
                    <div v-if="searchState.showDropdown"
                        class="absolute z-50 mt-1 w-full max-h-48 overflow-y-auto rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-800 shadow-xl shadow-slate-300/40 dark:shadow-black/30">
                        <button v-for="searchMat in searchState.results" :key="searchMat.id"
                            @mousedown.prevent="selectMaterial(rIdx, mIdx, searchMat)"
                            class="w-full text-left px-3 py-2.5 flex items-start gap-2.5 hover:bg-amber-50 dark:hover:bg-amber-950/20 transition-colors border-b border-slate-200 dark:border-white/5 last:border-0 cursor-pointer">
                            <Package class="w-4 h-4 text-slate-400 shrink-0 mt-0.5" />
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-medium text-slate-700 dark:text-slate-200 truncate">
                                    {{ searchMat.name }} {{ searchMat.model ? `(${searchMat.model})` : '' }}
                                </p>
                                <p class="text-[11px] text-slate-400 dark:text-slate-500 truncate">
                                    {{ [searchMat.color, searchMat.dimensions, searchMat.description].filter(Boolean).join(' · ') || `ID: ${searchMat.id}` }}
                                </p>
                            </div>
                        </button>
                        <div v-if="!searchState.results.length && !searchState.isSearching"
                            class="px-3 py-3 text-center text-[11px] text-slate-400 dark:text-slate-500 italic">
                            {{ $t('No materials found') }}
                        </div>
                    </div>
                    <p v-if="!searchState.showDropdown && !searchState.isSearching && searchState.query.length === 0"
                        class="mt-1 text-[11px] text-slate-400 dark:text-slate-500">
                        {{ $t('Type at least 2 characters to search') }}
                    </p>
                </div>

            </div>

            <div class="flex sm:flex-col justify-end w-full sm:w-auto mt-2 sm:mt-5">
                <button @click="emit('remove')"
                    class="p-1.5 rounded-lg text-slate-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 transition-colors sm:opacity-0 sm:group-hover/row:opacity-100 cursor-pointer"
                    :title="$t('Remove')">
                    <Trash2 class="w-4 h-4" />
                </button>
            </div>
        </div>
    </div>
</template>
