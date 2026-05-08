<script setup>
import { CheckCircle, AlertTriangle, FileText, ChevronDown, ChevronUp, ExternalLink, Trash2, RefreshCw } from 'lucide-vue-next';

const props = defineProps({
    result: { type: Object, required: true },
    rIdx: { type: Number, required: true },
    registeredCount: { type: Number, default: 0 },
    newCount: { type: Number, default: 0 },
    fileExt: { type: String, default: '' },
    hasPreview: { type: Boolean, default: false },
});

const emit = defineEmits(['toggle', 'scroll-to', 'open-preview', 'remove', 'reanalyze']);
</script>

<template>
    <div @click="emit('toggle')"
        class="flex flex-col sm:flex-row sm:items-center gap-4 px-4 sm:px-6 py-4 cursor-pointer hover:bg-slate-50 dark:hover:bg-white/[0.03] transition-colors">
        <div class="flex items-center gap-3 flex-1 min-w-0">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl" :class="{
                'bg-red-100 dark:bg-red-950/30': fileExt === 'pdf',
                'bg-emerald-100 dark:bg-emerald-950/30': ['xlsx', 'xls', 'csv'].includes(fileExt),
                'bg-indigo-100 dark:bg-indigo-950/30': !['pdf', 'xlsx', 'xls', 'csv'].includes(fileExt),
            }">
                <FileText class="w-5 h-5" :class="{
                    'text-red-500': fileExt === 'pdf',
                    'text-emerald-500': ['xlsx', 'xls', 'csv'].includes(fileExt),
                    'text-indigo-500': !['pdf', 'xlsx', 'xls', 'csv'].includes(fileExt),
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
            <button @click.stop="emit('reanalyze')"
                class="shrink-0 flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-300 dark:border-white/10 text-slate-400 dark:text-slate-500 text-xs font-medium hover:bg-amber-50 dark:hover:bg-amber-950/20 hover:text-amber-600 dark:hover:text-amber-400 hover:border-amber-300 dark:hover:border-amber-800/40 transition-colors cursor-pointer"
                :title="$t('Re-analyze')">
                <RefreshCw class="w-3.5 h-3.5" />
            </button>
            <button @click.stop="emit('remove')"
                class="shrink-0 flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-300 dark:border-white/10 text-slate-400 dark:text-slate-500 text-xs font-medium hover:bg-red-50 dark:hover:bg-red-950/20 hover:text-red-500 dark:hover:text-red-400 hover:border-red-300 dark:hover:border-red-800/40 transition-colors cursor-pointer"
                :title="$t('Remove document from import')">
                <Trash2 class="w-3.5 h-3.5" />
            </button>
            <button v-if="hasPreview" @click.stop="emit('open-preview', $event)"
                class="shrink-0 flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-300 dark:border-white/10 text-slate-500 dark:text-slate-400 text-xs font-medium hover:bg-slate-100 dark:hover:bg-white/10 hover:text-slate-700 dark:hover:text-slate-200 transition-colors cursor-pointer"
                :title="$t('View document')">
                <ExternalLink class="w-3.5 h-3.5" />
                <span class="hidden sm:inline">{{ $t('View') }}</span>
            </button>
        </div>
        <div class="flex items-center gap-2 pl-12 sm:pl-0">
            <button v-if="registeredCount" @click.stop="emit('scroll-to', 'registered')"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-100 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-400 text-xs font-medium hover:bg-emerald-200 dark:hover:bg-emerald-950/50 transition-colors cursor-pointer">
                <CheckCircle class="w-3 h-3" />
                {{ registeredCount }} {{ $t('matched') }}
            </button>
            <button v-if="newCount" @click.stop="emit('scroll-to', 'new')"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-100 dark:bg-amber-950/30 text-amber-700 dark:text-amber-400 text-xs font-medium hover:bg-amber-200 dark:hover:bg-amber-950/50 transition-colors cursor-pointer">
                <AlertTriangle class="w-3 h-3" />
                {{ newCount }} {{ $t('new') }}
            </button>
            <ChevronUp v-if="result.expanded" class="w-4 h-4 text-slate-400 ml-1" />
            <ChevronDown v-else class="w-4 h-4 text-slate-400 ml-1" />
        </div>
    </div>
</template>
