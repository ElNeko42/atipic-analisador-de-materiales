<script setup>
import { useTranslation } from '@/Composables/useTranslation';

const { __ } = useTranslation();

defineProps({
    messages: {
        type: Array,
        required: true,
    },
    isProcessing: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <div class="flex-1 overflow-y-auto p-4 bg-gray-50 dark:bg-gray-900 rounded-md mb-4 border border-gray-200 dark:border-gray-700 space-y-4">
        <div 
            v-for="msg in messages" 
            :key="msg.id"
            class="flex"
            :class="msg.isUser ? 'justify-end' : 'justify-start'"
        >
            <div 
                class="max-w-[80%] rounded-lg px-4 py-2"
                :class="[
                    msg.isUser 
                        ? 'bg-indigo-600 text-white' 
                        : msg.isError 
                            ? 'bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-200'
                            : 'bg-white dark:bg-gray-700 text-gray-800 dark:text-gray-200 shadow-sm'
                ]"
            >
                <div class="text-sm whitespace-pre-wrap">{{ msg.text }}</div>
                
                <!-- Metadata / Sources -->
                <div 
                    v-if="!msg.isUser && msg.metadata?.references?.length" 
                    class="mt-2 pt-2 border-t border-gray-200 dark:border-gray-600"
                >
                    <div class="text-xs font-semibold mb-1 opacity-70">{{ __('Sources:') }}</div>
                    <div class="flex flex-wrap gap-1">
                        <span 
                            v-for="(ref, idx) in msg.metadata.references" 
                            :key="idx"
                            class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 dark:bg-gray-600 text-gray-800 dark:text-gray-200"
                        >
                            {{ ref.name || ref.file_name || 'Source ' + (idx + 1) }}
                        </span>
                    </div>
                </div>

                <!-- Timestamp -->
                <div 
                    class="text-xs mt-1 text-right opacity-70"
                    :class="msg.isUser ? 'text-indigo-100' : 'text-gray-500 dark:text-gray-400'"
                >
                    {{ new Date(msg.timestamp).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}
                </div>
            </div>
        </div>
        
        <!-- Typing Indicator -->
        <div v-if="isProcessing" class="flex justify-start">
            <div class="bg-gray-200 dark:bg-gray-700 rounded-lg px-4 py-2 animate-pulse">
                <span class="text-gray-500 dark:text-gray-400 text-sm">...</span>
            </div>
        </div>
    </div>
</template>
