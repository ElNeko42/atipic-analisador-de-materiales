<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    label: { type: String, required: true },
    field: { type: String, required: true },
    currentSort: { type: String },
    currentDirection: { type: String },
    queryParams: { type: Object, default: () => ({}) },
    routeParams: { type: Object, default: () => ({}) },
    sortName: { type: String, default: 'sort' },
    directionName: { type: String, default: 'direction' },
});

const emit = defineEmits(['sort']);

const nextDirection = computed(() => {
    if (props.currentSort !== props.field) return 'asc';
    return props.currentDirection === 'asc' ? 'desc' : 'asc';
});

const isActive = computed(() => props.currentSort === props.field);

const sortQuery = computed(() => {
    return {
        ...props.routeParams,
        ...props.queryParams,
        [props.sortName]: props.field,
        [props.directionName]: nextDirection.value,
    };
});

const onClick = (e) => {
    e.preventDefault();
    emit('sort', props.field, nextDirection.value);
};
</script>

<template>
    <th class="px-6 py-3 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">
        <Link
            v-if="field"
            :href="route(route().current(), sortQuery)"
            class="flex items-center gap-1 hover:text-gray-700 dark:hover:text-gray-200 transition-colors"
            @click="onClick"
        >
            {{ label }}
            <span v-if="isActive">
                <svg v-if="currentDirection === 'asc'" xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" />
                </svg>
                <svg v-else xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
            </span>
            <span v-else class="text-gray-300 dark:text-gray-600">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4" />
                </svg>
            </span>
        </Link>
        <span v-else>{{ label }}</span>
    </th>
</template>
