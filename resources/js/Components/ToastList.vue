<script setup>
import { computed, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import useToast from '@/Composables/useToast';
import { useTranslation } from '@/Composables/useTranslation';
import Toast from '@/Components/Toast.vue';

const page = usePage();
const { state, add, remove, pauseTimer, resumeTimer } = useToast();
const { __ } = useTranslation();

const flash = computed(() => page.props.flash);

watch(flash, (newValue) => {
    if (!newValue) return;
    const hasMessages = newValue.success || newValue.error || newValue.warning || newValue.info || newValue.message;
    
    if (!hasMessages) return;
    
    const group = newValue.group ?? null;

    if (newValue.success) {
        add({ type: 'success', title: __('Success'), message: newValue.success, duration: 5000, group });
    }
    if (newValue.error) {
        add({ type: 'error', title: __('Error'), message: newValue.error, duration: 15000, group });
    }
    if (newValue.warning) {
        add({ type: 'warning', title: __('Warning'), message: newValue.warning, duration: 7000, group });
    }
    if (newValue.info) {
        add({ type: 'info', title: __('Info'), message: newValue.info, duration: 3000, group });
    }
    if (newValue.message) {
        add({ type: 'info', title: __('Message'), message: newValue.message, duration: 3000, group });
    }
    
    page.props.flash = { success: null, error: null, warning: null, info: null, message: null };
}, { deep: true, immediate: true });

function removeToast(id) {
    remove(id);
}
</script>

<template>
    <div
        aria-live="assertive"
        class="pointer-events-none fixed inset-0 flex items-end px-4 py-6 sm:p-6 z-50 justify-end"
    >
        <div class="flex w-full flex-col items-end space-y-4 max-w-sm">
            <TransitionGroup
                enter-active-class="transform ease-out duration-300 transition"
                enter-from-class="translate-y-2 opacity-0 sm:translate-y-0 sm:translate-x-2"
                enter-to-class="translate-y-0 opacity-100 sm:translate-x-0"
                leave-active-class="transition ease-in duration-300"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <Toast
                    v-for="item in state.items"
                    :key="item.id"
                    :type="item.type"
                    :title="item.title"
                    :message="item.message"
                    :dismissible="item.dismissible"
                    @remove="removeToast(item.id)"
                    @pause="pauseTimer(item.id)"
                    @resume="resumeTimer(item.id)"
                />
            </TransitionGroup>
        </div>
    </div>
</template>
