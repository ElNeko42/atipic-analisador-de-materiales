<script setup>
import { computed } from 'vue';
import { ChevronUp, ChevronDown, ChevronsUpDown } from 'lucide-vue-next';

const props = defineProps({
    label: { type: String, required: true },
    field: { type: String, required: true },
    currentSort: { type: String },
    currentDirection: { type: String },
});

const emit = defineEmits(['sort']);

const isActive = computed(() => props.currentSort === props.field);

const onClick = () => {
    emit('sort', props.field);
};
</script>

<template>
    <th class="px-6 py-3 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">
        <button
            type="button"
            class="flex items-center gap-1 hover:text-gray-700 dark:hover:text-gray-200 transition-colors cursor-pointer"
            @click="onClick"
        >
            {{ label }}
            <span v-if="isActive">
                <ChevronUp v-if="currentDirection === 'asc'" class="h-3 w-3" />
                <ChevronDown v-else class="h-3 w-3" />
            </span>
            <span v-else class="text-gray-300 dark:text-gray-600">
                <ChevronsUpDown class="h-3 w-3" />
            </span>
        </button>
    </th>
</template>
