<script setup>
import { useTranslation } from '@/Composables/useTranslation';
import { Send, Loader2 } from 'lucide-vue-next';

const { __ } = useTranslation();

const model = defineModel({
    type: String,
    default: '',
});

defineProps({
    isProcessing: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['send']);

const sendMessage = () => {
    if (!model.value.trim() || false) return;
    emit('send');
};
</script>

<template>
    <div class="flex gap-2">
        <input 
            type="text" 
            v-model="model"
            @keyup.enter="sendMessage"
            class="flex-1 rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:opacity-50" 
            :placeholder="__('Type your message here...')"
            :disabled="isProcessing"
        >
        <button 
            @click="sendMessage"
            :disabled="isProcessing || !model.trim()"
            class="px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center min-w-[80px]"
        >
            <span v-if="!isProcessing" class="flex items-center gap-2">
                {{ __('Send') }}
                <Send class="w-4 h-4" />
            </span>
            <span v-else>
                <Loader2 class="animate-spin h-5 w-5 text-white" />
            </span>
        </button>
    </div>
</template>
