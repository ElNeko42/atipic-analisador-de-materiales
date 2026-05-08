<script setup>
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/Buttons/SecondaryButton.vue';
import { RefreshCw } from 'lucide-vue-next';

defineProps({
    show: { type: Boolean, default: false },
    fileName: { type: String, default: '' },
});

const emit = defineEmits(['close', 'confirm']);
</script>

<template>
    <Modal :show="show" max-width="sm" @close="emit('close')">
        <div class="p-6">
            <div class="flex items-start gap-4">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-amber-100 dark:bg-amber-900/30">
                    <RefreshCw class="h-5 w-5 text-amber-600 dark:text-amber-400" />
                </div>
                <div class="flex-1 min-w-0">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                        {{ $t('Re-analyze this file?') }}
                    </h3>
                    <p v-if="fileName" class="mt-1 text-sm font-medium text-slate-600 dark:text-slate-300 truncate">
                        {{ fileName }}
                    </p>
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                        {{ $t('This will restart the AI analysis for this file. The current extracted data will be replaced.') }}
                    </p>
                </div>
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <SecondaryButton @click="emit('close')">
                    {{ $t('Cancel') }}
                </SecondaryButton>
                <button @click="emit('confirm')"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-amber-500 text-white text-sm font-semibold hover:bg-amber-600 transition-colors cursor-pointer">
                    <RefreshCw class="w-4 h-4" />
                    {{ $t('Confirm re-analysis') }}
                </button>
            </div>
        </div>
    </Modal>
</template>
