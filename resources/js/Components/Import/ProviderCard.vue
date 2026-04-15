<script setup>
import { inject } from 'vue';
import { inputClass } from '@/Composables/useImportResults';
import { CheckCircle, Building2, Link2, Unlink, GitMerge, Search, Loader2 } from 'lucide-vue-next';

const props = defineProps({
    result: { type: Object, required: true },
    rIdx: { type: Number, required: true },
    isPrimary: { type: Boolean, required: true },
    masterName: { type: String, default: null },
    otherProviders: { type: Array, default: () => [] },
    showMergeMenu: { type: Boolean, default: false },
    providerSearchState: { type: Object, required: true },
    totalResults: { type: Number, default: 1 },
});

const emit = defineEmits(['unmerge', 'toggle-merge-menu', 'merge-with', 'provider-search-input', 'select-db-provider']);

const { hasError, fieldClass, clearError } = inject('importValidation');
</script>

<template>
    <div class="px-4 sm:px-6 py-4 border-t border-violet-300/80 dark:border-violet-900/40 bg-violet-100 dark:bg-violet-950/30">
        <div class="flex items-center gap-2 mb-3">
            <Building2 class="w-6 h-6 text-violet-700 dark:text-violet-300" />
            <span class="text-md font-semibold text-violet-800 dark:text-violet-200 uppercase tracking-wider flex-1 min-w-0 truncate">
                {{ $t('Supplier') }} : {{ result.extracted_provider.name }}
            </span>
            <span v-if="result.existing_provider_id"
                class="shrink-0 inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400"
                :title="$t('Supplier already registered')">
                <CheckCircle class="w-3 h-3" />
                {{ $t('Registered') }}
            </span>

            <template v-if="!isPrimary">
                <div class="flex items-center gap-1.5 shrink-0">
                    <span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg bg-indigo-100 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 text-[11px] font-medium">
                        <Link2 class="w-3 h-3" />
                        {{ $t('Linked to') }} {{ masterName }}
                    </span>
                    <button @click.stop="emit('unmerge')"
                        class="flex items-center gap-1 px-2 py-1 rounded-lg text-[11px] text-slate-500 dark:text-slate-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/30 border border-slate-300 dark:border-white/10 transition-colors cursor-pointer"
                        :title="$t('Unlink provider')">
                        <Unlink class="w-3 h-3" />
                        {{ $t('Unlink') }}
                    </button>
                </div>
            </template>

            <template v-else-if="totalResults > 1">
                <div class="relative shrink-0">
                    <button @click.stop="emit('toggle-merge-menu')"
                        class="flex items-center gap-1.5 px-2 py-1 rounded-lg text-[11px] text-slate-500 dark:text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-950/30 border border-slate-300 dark:border-white/10 transition-colors cursor-pointer"
                        :title="$t('Link to another provider')">
                        <GitMerge class="w-3.5 h-3.5" />
                        {{ $t('Same as...') }}
                    </button>
                    <div v-if="showMergeMenu" @click.stop
                        class="absolute right-0 top-full mt-1 z-50 w-[320px] rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-800 shadow-xl shadow-slate-300/40 dark:shadow-black/30 overflow-hidden">
                        <div v-if="otherProviders.length">
                            <div class="px-3 py-2 border-b border-slate-200 dark:border-white/5">
                                <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                    {{ $t('From this import') }}</p>
                            </div>
                            <div class="max-h-40 overflow-y-auto">
                                <button v-for="op in otherProviders" :key="op.rIdx"
                                    @mousedown.prevent="emit('merge-with', op.rIdx)"
                                    class="w-full text-left px-3 py-2.5 hover:bg-indigo-50 dark:hover:bg-indigo-950/20 transition-colors border-b border-slate-100 dark:border-white/5 last:border-0 cursor-pointer">
                                    <p class="text-xs font-medium text-slate-700 dark:text-slate-200 truncate">{{ op.name || $t('Unknown') }}</p>
                                    <p class="text-[11px] text-slate-400 dark:text-slate-500 truncate">{{ op.fileName }}</p>
                                </button>
                            </div>
                        </div>

                        <div class="px-3 py-2 border-b border-t border-slate-200 dark:border-white/5 bg-slate-50 dark:bg-white/[0.02]">
                            <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">
                                {{ $t('Search in database') }}</p>
                            <div class="relative">
                                <Search class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-400 pointer-events-none" />
                                <input type="text" v-model="providerSearchState.query"
                                    @input="emit('provider-search-input')"
                                    @click.stop
                                    :placeholder="$t('Search by name, NIF or email...')"
                                    class="w-full min-w-0 h-8 pl-8 pr-8 text-xs rounded-lg border border-slate-300 dark:border-white/10 bg-white dark:bg-white/5 text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:ring-2 focus:ring-indigo-400/30 focus:border-indigo-400 outline-none transition-all" />
                                <Loader2 v-if="providerSearchState.isSearching"
                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-indigo-400 animate-spin" />
                            </div>
                        </div>

                        <div v-if="providerSearchState.results.length" class="max-h-48 overflow-y-auto">
                            <button v-for="dbp in providerSearchState.results" :key="dbp.id"
                                @mousedown.prevent="emit('select-db-provider', dbp)"
                                class="w-full text-left px-3 py-2.5 flex items-start gap-2.5 hover:bg-emerald-50 dark:hover:bg-emerald-950/20 transition-colors border-b border-slate-200 dark:border-white/5 last:border-0 cursor-pointer">
                                <Building2 class="w-4 h-4 text-emerald-500 shrink-0 mt-0.5" />
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-medium text-slate-700 dark:text-slate-200 truncate">{{ dbp.name }}</p>
                                    <p class="text-[11px] text-slate-400 dark:text-slate-500 truncate">
                                        {{ [dbp.nif, dbp.email].filter(Boolean).join(' · ') || $t('No additional data') }}
                                    </p>
                                </div>
                            </button>
                        </div>
                        <div v-else-if="providerSearchState.searched && !providerSearchState.isSearching"
                            class="px-3 py-3 text-center text-[11px] text-slate-400 dark:text-slate-500 italic">
                            {{ $t('No providers found') }}
                        </div>
                        <div v-else-if="!otherProviders.length && !providerSearchState.query"
                            class="px-3 py-3 text-[11px] text-slate-400 italic">
                            {{ $t('Type at least 2 characters to search') }}
                        </div>

                        <div class="px-3 py-2 border-t border-slate-200 dark:border-white/5">
                            <button @click.stop="emit('toggle-merge-menu')"
                                class="text-[11px] text-slate-400 hover:text-slate-600 transition-colors cursor-pointer">
                                {{ $t('Cancel') }}
                            </button>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <template v-if="!isPrimary">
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
                <p v-if="hasError(`r${rIdx}.prov.name`)" class="text-[10px] text-red-500 mt-0.5">{{ $t('Supplier name is required') }}</p>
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
</template>
