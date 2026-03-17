<script setup>
import { Asterisk } from 'lucide-vue-next';

defineProps({
    value: {
        type: String,
    },
    required: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
        <span v-if="value">{{ value }}</span>
        <span v-else><slot /></span>
        <span v-if="required" class="text-red-500 ml-0.5" :title="$t('Required')">
            <Asterisk class="h-4 w-4 inline" />
        </span>
    </label>
</template>
