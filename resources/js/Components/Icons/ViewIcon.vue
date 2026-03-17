<script setup>
import { Link } from '@inertiajs/vue3';
import { Eye } from 'lucide-vue-next';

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
        class="text-emerald-600 hover:text-emerald-900 dark:text-emerald-400 dark:hover:text-emerald-300 transition-colors cursor-pointer" 
        :title="title"
    >
        <Eye class="w-4 h-4" />
    </Link>
</template>
