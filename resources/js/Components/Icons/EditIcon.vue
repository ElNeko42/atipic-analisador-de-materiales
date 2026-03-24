<script setup>
import { Link } from '@inertiajs/vue3';
import { Pencil } from 'lucide-vue-next';

defineProps({
    href: {
        type: String,
        required: true,
    },
    title: {
        type: String,
        default: '',
    },
});
</script>

<template>
    <Link 
        :href="href" 
        class="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-300 transition-colors"
        :title="title"
    >
        <Pencil class="w-4 h-4" />
    </Link>
</template>
