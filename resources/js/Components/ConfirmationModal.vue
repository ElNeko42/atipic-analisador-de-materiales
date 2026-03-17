<script setup>
import { computed } from 'vue';
import Modal from '@/Components/Modal.vue';
import DangerButton from '@/Components/Buttons/DangerButton.vue';
import SecondaryButton from '@/Components/Buttons/SecondaryButton.vue';
import { AlertTriangle } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: null,
    },
    message: {
        type: String,
        default: null,
    },
    confirmText: {
        type: String,
        default: null,
    },
    cancelText: {
        type: String,
        default: null,
    },
    maxWidth: {
        type: String,
        default: 'md',
    },
});

const emit = defineEmits(['close', 'confirm']);

const withTranslatedFallback = (value, fallbackKey) => {
    if (value === null) {
        return trans(fallbackKey);
    }
    return value;
};

const resolvedTitle = computed(() => withTranslatedFallback(props.title, 'Confirm Action'));
const resolvedMessage = computed(() => withTranslatedFallback(props.message, 'Are you sure you want to perform this action? This cannot be undone.'));
const resolvedConfirmText = computed(() => withTranslatedFallback(props.confirmText, 'Delete'));
const resolvedCancelText = computed(() => withTranslatedFallback(props.cancelText, 'Cancel'));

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
                        {{ resolvedTitle }}
                    </h3>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">
                        {{ resolvedMessage }}
                    </p>
                </div>
            </div>

            <div class="mt-8 flex justify-end gap-3">
                <SecondaryButton @click="close">
                    {{ resolvedCancelText }}
                </SecondaryButton>

                <DangerButton @click="confirm">
                    {{ resolvedConfirmText }}
                </DangerButton>
            </div>
        </div>
    </Modal>
</template>
