<script setup>
import { Trash2 } from 'lucide-vue-next';

defineProps({
    title: {
        type: String,
        default: '',
    },
});

defineEmits(['click']);
</script>

<template>
    <button 
        @click="$emit('click')"
        class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300 cursor-pointer transition-colors"
        :title="title"
    >
        <Trash2 class="w-4 h-4" />
    </button>
</template>
