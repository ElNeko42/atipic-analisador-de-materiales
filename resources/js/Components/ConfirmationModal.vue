<script setup>
import Modal from '@/Components/Modal.vue';
import DangerButton from '@/Components/DangerButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { AlertTriangle } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: trans('Confirm Action'),
    },
    message: {
        type: String,
        default: trans('Are you sure you want to perform this action? This cannot be undone.'),
    },
    confirmText: {
        type: String,
        default: trans('Delete'),
    },
    cancelText: {
        type: String,
        default: trans('Cancel'),
    },
    maxWidth: {
        type: String,
        default: 'md',
    },
});

const emit = defineEmits(['close', 'confirm']);

const close = () => {
    emit('close');
};

const confirm = () => {
    emit('confirm');
};
</script>

<template>
    <Modal :show="show" :max-width="maxWidth" @close="close">
        <div class="p-6">
            <div class="flex items-center gap-4">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-red-100 dark:bg-red-900/30">
                    <AlertTriangle class="h-6 w-6 text-red-600 dark:text-red-400" />
                </div>
                <div>
                    <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                        {{ title }}
                    </h3>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">
                        {{ message }}
                    </p>
                </div>
            </div>

            <div class="mt-8 flex justify-end gap-3">
                <SecondaryButton @click="close">
                    {{ cancelText }}
                </SecondaryButton>

                <DangerButton @click="confirm">
                    {{ confirmText }}
                </DangerButton>
            </div>
        </div>
    </Modal>
</template>
