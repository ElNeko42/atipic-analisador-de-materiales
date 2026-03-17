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
});
</script>

<template>
    <component
        :is="as === 'Link' ? Link : as"
        :href="href"
        class="inline-flex items-center rounded-md border border-transparent bg-red-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-red-500 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 active:bg-red-700 dark:focus:ring-offset-gray-800 cursor-pointer"
    >
        <slot />
    </component>
</template>
