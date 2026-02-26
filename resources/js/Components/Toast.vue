<script setup>
import { computed } from 'vue';
import { X, CheckCircle, AlertTriangle, Info, XCircle } from 'lucide-vue-next';
import { useTranslation } from '@/Composables/useTranslation';

const props = defineProps({
    message: String,
    title: String,
    type: {
        type: String,
        default: 'info',
    },
    dismissible: {
        type: Boolean,
        default: true,
    }
});

const emit = defineEmits(['remove', 'pause', 'resume']);
const { __ } = useTranslation();

const icon = computed(() => {
    switch (props.type) {
        case 'success': return CheckCircle;
        case 'error': return XCircle;
        case 'warning': return AlertTriangle;
        case 'info':
        default: return Info;
    }
});

const containerClasses = computed(() => {
    const baseClasses = 'pointer-events-auto w-full max-w-sm overflow-hidden rounded-lg bg-white shadow-lg ring-1 ring-black/5';
    switch (props.type) {
        case 'success':
            return baseClasses + ' border-l-4 border-green-500';
        case 'error':
            return baseClasses + ' border-l-4 border-red-500';
        case 'warning':
            return baseClasses + ' border-l-4 border-yellow-500';
        case 'info':
        default:
            return baseClasses + ' border-l-4 border-blue-500';
    }
});

const iconColorClass = computed(() => {
    switch (props.type) {
        case 'success': return 'text-green-500';
        case 'error': return 'text-red-500';
        case 'warning': return 'text-yellow-500';
        case 'info':
        default: return 'text-blue-500';
    }
});
</script>

<template>
    <div :class="containerClasses" role="alert" @mouseenter="$emit('pause')" @mouseleave="$emit('resume')">
        <div class="p-4">
            <div class="flex items-start">
                <div class="flex-shrink-0">
                    <component :is="icon" :class="['h-6 w-6', iconColorClass]" aria-hidden="true" />
                </div>
                <div class="ml-3 w-0 flex-1 pt-0.5">
                    <p v-if="title" class="text-sm font-medium text-gray-900">{{ title }}</p>
                    <p class="text-sm text-gray-500 break-words">{{ message }}</p>
                </div>
                <div class="ml-4 flex flex-shrink-0">
                    <button
                        v-if="dismissible"
                        type="button"
                        @click="$emit('remove')"
                        class="inline-flex rounded-md bg-white text-gray-400 hover:text-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 cursor-pointer"
                    >
                        <span class="sr-only">{{ __('Close') }}</span>
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
