<script setup>
import { CheckCircle, AlertTriangle, Plus } from 'lucide-vue-next';
import MaterialRow from './MaterialRow.vue';

const props = defineProps({
    rIdx: { type: Number, required: true },
    allMaterials: { type: Array, required: true },
    filteredMaterials: { type: Array, required: true },
    totalCount: { type: Number, required: true },
    activeFilter: { type: String, default: '' },
    variant: { type: String, default: 'registered' },
    sectionId: { type: String, required: true },
});

const emit = defineEmits(['add-material', 'remove-material']);

const isRegistered = props.variant === 'registered';
</script>

<template>
    <div :id="sectionId" class="border-t border-slate-200 dark:border-white/5">
        <div class="px-4 sm:px-6 py-3 flex items-center gap-2"
            :class="isRegistered ? 'bg-emerald-100/80 dark:bg-emerald-950/10' : 'bg-amber-100/80 dark:bg-amber-950/10'">
            <CheckCircle v-if="isRegistered" class="w-4 h-4 text-emerald-500" />
            <AlertTriangle v-else class="w-4 h-4 text-amber-500" />
            <span class="text-xs font-semibold uppercase tracking-wider"
                :class="isRegistered ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400'">
                {{ isRegistered ? $t('Registered Materials') : $t('New Materials Detected') }}
                ({{ filteredMaterials.length }}<template v-if="activeFilter">/{{ totalCount }}</template>)
            </span>
        </div>

        <div v-if="filteredMaterials.length" class="divide-y divide-slate-200 dark:divide-white/[0.06]">
            <MaterialRow
                v-for="(mat, matLocalIdx) in filteredMaterials"
                :key="mat.index"
                :mat="mat"
                :rIdx="rIdx"
                :mIdx="allMaterials.indexOf(mat)"
                :variant="variant"
                :row-index="matLocalIdx"
                @remove="emit('remove-material', rIdx, allMaterials.indexOf(mat))"
            />
        </div>

        <div v-if="activeFilter && !filteredMaterials.length"
            class="px-6 py-4 text-center text-xs text-slate-400 dark:text-slate-500 italic">
            {{ $t('No materials match the filter') }}
        </div>

        <div v-if="!isRegistered" class="px-4 sm:px-6 py-3 border-t border-slate-200 dark:border-white/5">
            <button @click="emit('add-material', rIdx)"
                class="flex items-center gap-2 px-4 py-2 rounded-xl border border-dashed border-slate-300 dark:border-white/15 text-xs text-slate-500 dark:text-slate-400 hover:text-indigo-500 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-500/40 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20 transition-colors cursor-pointer">
                <Plus class="w-3.5 h-3.5" />
                {{ $t('Add new material') }}
            </button>
        </div>
    </div>
</template>
