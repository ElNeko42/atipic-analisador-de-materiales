<script setup>
import { computed, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import useToast from '@/Composables/useToast';
import { trans } from 'laravel-vue-i18n';
import Toast from '@/Components/Toast.vue';

const page = usePage();
const { state, add, remove, pauseTimer, resumeTimer } = useToast();

const flash = computed(() => page.props.flash);

const titleMap = {
    success: 'Success',
    error: 'Error',
    warning: 'Warning',
    info: 'Info',
};

const durationMap = {
    success: 5000,
    error: 15000,
    warning: 7000,
    info: 3000,
};

watch(flash, (newValue) => {
    if (!newValue?.toastType || !newValue?.toastMessage) return;

    const type = newValue.toastType;
    add({
        type,
        title: trans(titleMap[type] ?? 'Info'),
        message: newValue.toastMessage,
        duration: durationMap[type] ?? 5000,
        group: newValue.toastGroup ?? null,
    });

    page.props.flash = { toastType: null, toastMessage: null, toastGroup: null };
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
