<script setup>
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';

defineProps({
    links: {
        type: Array,
        required: true,
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['page-change']);

const onClick = (link, e) => {
    if (link.url) {
        e.preventDefault();
        emit('page-change', link.url);
    }
};
</script>

<template>
    <div v-if="links.length > 3" :class="['flex flex-wrap justify-end -mb-1', compact ? 'mt-2' : 'mt-4']">
        <template v-for="(link, key) in links" :key="key">
            <div
                v-if="link.url === null"
                :class="[
                    'mr-1 mb-1 border rounded dark:border-gray-700 dark:text-gray-500 text-gray-400',
                    compact ? 'px-2 py-1 text-xs' : 'px-4 py-3 text-sm leading-4'
                ]"
            >
                <ChevronLeft v-if="link.label.includes('pagination.previous')" :class="compact ? 'w-3 h-3' : 'w-4 h-4'" />
                <ChevronRight v-else-if="link.label.includes('pagination.next')" :class="compact ? 'w-3 h-3' : 'w-4 h-4'" />
                <span v-else v-html="link.label"></span>
            </div>
            <Link
                v-else
                :class="[
                    'mr-1 mb-1 border rounded hover:bg-white focus:border-indigo-500 focus:text-indigo-500 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-700 transition-colors flex items-center cursor-pointer',
                    compact ? 'px-2 py-1 text-xs' : 'px-4 py-3 text-sm leading-4',
                    link.active ? 'bg-white dark:bg-gray-700 font-bold' : ''
                ]"
                :href="link.url"
                @click="onClick(link, $event)"
            >
                <ChevronLeft v-if="link.label.includes('pagination.previous')" :class="compact ? 'w-3 h-3' : 'w-4 h-4'" />
                <ChevronRight v-else-if="link.label.includes('pagination.next')" :class="compact ? 'w-3 h-3' : 'w-4 h-4'" />
                <span v-else v-html="link.label"></span>
            </Link>
        </template>
    </div>
</template>
