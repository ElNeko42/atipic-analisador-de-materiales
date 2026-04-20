<script setup>
import { computed, ref, onMounted, onBeforeUnmount } from 'vue';
import { CheckCircle, XCircle, Loader2, FileText, Package } from 'lucide-vue-next';

const props = defineProps({
    files: { type: Array, default: () => [] },
    status: { type: String, default: 'processing' },
});

const now = ref(Date.now());
let ticker = null;

onMounted(() => {
    ticker = setInterval(() => { now.value = Date.now(); }, 1000);
});

onBeforeUnmount(() => {
    if (ticker) clearInterval(ticker);
});

const startedAt = (file) => {
    if (!file.created_at) return null;
    const t = new Date(file.created_at).getTime();
    return Number.isFinite(t) ? t : null;
};

const elapsedSeconds = (file) => {
    const t = startedAt(file);
    if (!t) return 0;
    return Math.max(0, Math.floor((now.value - t) / 1000));
};

const formatElapsed = (seconds) => {
    if (seconds < 60) return `${seconds}s`;
    const m = Math.floor(seconds / 60);
    const s = seconds % 60;
    return `${m}m ${s.toString().padStart(2, '0')}s`;
};

const completedCount = computed(() =>
    props.files.filter(f => f.status === 'completed').length
);

const errorCount = computed(() =>
    props.files.filter(f => f.status === 'error').length
);

const processingCount = computed(() =>
    props.files.filter(f => f.status === 'processing').length
);

const totalCount = computed(() => props.files.length);

const progressPercent = computed(() => {
    if (totalCount.value === 0) return 0;
    const done = completedCount.value + errorCount.value;
    return Math.round((done / totalCount.value) * 100);
});

const isFinished = computed(() =>
    ['completed', 'completed_with_errors', 'error', 'cancelled'].includes(props.status)
);

const hasProcessing = computed(() => processingCount.value > 0);

const statusIcon = (status) => {
    switch (status) {
        case 'completed':  return CheckCircle;
        case 'error':      return XCircle;
        case 'processing': return Loader2;
        default:           return FileText;
    }
};

const statusColor = (status) => {
    switch (status) {
        case 'completed':  return 'text-emerald-500';
        case 'error':      return 'text-red-500';
        case 'processing': return 'text-indigo-500 animate-spin';
        default:           return 'text-slate-400';
    }
};

const fileExtension = (name) => {
    const ext = name?.split('.').pop()?.toLowerCase();
    return ext || '';
};
</script>

<template>
    <div class="w-full max-w-xl mx-auto px-4 sm:px-0">

        <div class="text-center mb-6">
            <div class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full"
                :class="isFinished
                    ? 'bg-emerald-100 dark:bg-emerald-950/40'
                    : 'bg-indigo-100 dark:bg-indigo-950/40'">
                <Package v-if="isFinished" class="h-8 w-8 text-emerald-500 dark:text-emerald-400" />
                <Loader2 v-else class="h-8 w-8 text-indigo-500 dark:text-indigo-400 animate-spin" />
            </div>
            <h3 class="text-lg font-bold text-slate-800 dark:text-slate-100">
                {{ isFinished
                    ? $t('Processing completed')
                    : $t('Processing documents...') }}
            </h3>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                {{ completedCount }} / {{ totalCount }} {{ $t('documents processed') }}
                <span v-if="errorCount > 0" class="text-red-500">
                    · {{ errorCount }} {{ $t('with errors') }}
                </span>
            </p>
        </div>

        <div class="mb-6">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-medium text-slate-500 dark:text-slate-400">
                    {{ $t('Progress') }}
                </span>
                <span class="text-xs font-bold tabular-nums"
                    :class="isFinished ? 'text-emerald-600 dark:text-emerald-400' : 'text-indigo-600 dark:text-indigo-400'">
                    {{ isFinished ? 100 : progressPercent }}%
                </span>
            </div>
            <div class="relative h-2.5 w-full rounded-full bg-slate-200 dark:bg-white/10 overflow-hidden">
                <div
                    class="h-full rounded-full transition-all duration-500 ease-out"
                    :class="isFinished ? 'bg-emerald-500' : 'bg-indigo-500'"
                    :style="{ width: (isFinished ? 100 : progressPercent) + '%' }"
                />
                <div v-if="hasProcessing && !isFinished"
                    class="absolute inset-0 rounded-full overflow-hidden pointer-events-none">
                    <div class="h-full w-1/3 bg-gradient-to-r from-transparent via-white/40 to-transparent animate-[shimmer_1.8s_infinite]" />
                </div>
            </div>
        </div>

        <div class="space-y-2 max-h-[240px] overflow-y-auto overscroll-contain pr-1">
            <div
                v-for="file in files"
                :key="file.index"
                class="flex items-center gap-3 px-4 py-3 rounded-xl border transition-all"
                :class="{
                    'bg-emerald-50 dark:bg-emerald-950/20 border-emerald-300 dark:border-emerald-800/30': file.status === 'completed',
                    'bg-red-50 dark:bg-red-950/20 border-red-300 dark:border-red-800/30': file.status === 'error',
                    'bg-amber-50 dark:bg-amber-950/20 border-amber-300 dark:border-amber-800/30': file.status === 'processing' && file.attempt > 1,
                    'bg-white dark:bg-white/5 border-slate-300 dark:border-white/10 shadow-sm relative overflow-hidden': file.status === 'processing' && !(file.attempt > 1),
                    'bg-slate-100 dark:bg-white/[0.02] border-slate-200 dark:border-white/10': !['completed','error','processing'].includes(file.status),
                }"
            >
                <div v-if="file.status === 'processing'"
                    class="absolute inset-0 pointer-events-none bg-gradient-to-r from-transparent via-indigo-500/5 to-transparent animate-[shimmer_2s_infinite]" />

                <div class="relative shrink-0 flex h-9 w-9 items-center justify-center rounded-lg text-[10px] font-bold uppercase"
                    :class="{
                        'bg-red-100 dark:bg-red-950/40 text-red-500': fileExtension(file.file_name) === 'pdf',
                        'bg-emerald-100 dark:bg-emerald-950/40 text-emerald-600': ['xlsx','xls','csv'].includes(fileExtension(file.file_name)),
                    }">
                    {{ fileExtension(file.file_name) }}
                </div>

                <div class="relative flex-1 min-w-0">
                    <p class="text-sm font-medium text-slate-700 dark:text-slate-200 truncate">
                        {{ file.file_name }}
                    </p>

                    <p v-if="file.status === 'completed' && file.provider_name"
                        class="text-xs text-slate-500 dark:text-slate-500 truncate">
                        {{ file.provider_name }}
                        <span v-if="file.total_materials"> · {{ file.total_materials }} {{ $t('materials') }}</span>
                    </p>

                    <p v-else-if="file.status === 'error'" class="text-xs text-red-500 truncate">
                        {{ file.error || $t('Processing error') }}
                        <span v-if="file.attempt && file.max_attempts && file.attempt < file.max_attempts"
                            class="ml-1 text-amber-500">
                            · {{ $t('retrying') }} {{ file.attempt }}/{{ file.max_attempts }}
                        </span>
                    </p>

                    <div v-else-if="file.status === 'processing'" class="flex items-center justify-between gap-2 mt-0.5">
                        <p class="text-xs truncate"
                            :class="file.attempt > 1 ? 'text-amber-500' : 'text-indigo-500'">
                            <template v-if="file.attempt > 1">
                                {{ $t('Retrying') }} ({{ file.attempt }}/{{ file.max_attempts }})
                            </template>
                            <template v-else>
                                {{ $t('Analyzing with AI') }}<span class="inline-flex">
                                    <span class="animate-bounce" style="animation-delay:0ms">.</span>
                                    <span class="animate-bounce" style="animation-delay:150ms">.</span>
                                    <span class="animate-bounce" style="animation-delay:300ms">.</span>
                                </span>
                            </template>
                        </p>
                        <span class="shrink-0 text-[10px] font-mono text-slate-400 dark:text-slate-500 tabular-nums">
                            {{ formatElapsed(elapsedSeconds(file)) }}
                        </span>
                    </div>

                    <p v-else class="text-xs text-slate-400">
                        {{ $t('Waiting...') }}
                    </p>
                </div>

                <component
                    :is="statusIcon(file.status)"
                    class="relative w-4.5 h-4.5 shrink-0"
                    :class="statusColor(file.status)"
                />
            </div>
        </div>
    </div>
</template>

<style>
@keyframes shimmer {
    0%   { transform: translateX(-100%); }
    100% { transform: translateX(400%); }
}
</style>
