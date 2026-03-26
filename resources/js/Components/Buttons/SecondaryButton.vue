<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    as: {
        type: [String, Object],
        default: 'button',
    },
    href: {
        type: String,
    },
    type: {
        type: String,
        default: 'button',
    },
});
</script>

<template>
    <component
        :is="as === 'Link' ? Link : as"
        :type="as === 'button' ? type : undefined"
        :href="href"
        class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm transition duration-150 ease-in-out hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:opacity-25 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700 dark:focus:ring-offset-gray-800 cursor-pointer"
    >
        <slot />
    </component>
</template>
