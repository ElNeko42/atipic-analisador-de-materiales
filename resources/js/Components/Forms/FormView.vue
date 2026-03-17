<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/Buttons/PrimaryButton.vue';
import DangerButton from '@/Components/Buttons/DangerButton.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import { Head } from '@inertiajs/vue3';

defineProps({
    title: {
        type: String,
        required: true,
    },
    submitLabel: {
        type: String,
    },
    processing: {
        type: Boolean,
    },
    recentlySuccessful: {
        type: Boolean,
    },
    cancelRoute: {
        type: String,
    },
    unsavedChanges: {
        type: Object,
    },
});

defineEmits(['submitted']);
</script>

<template>
    <Head :title="title" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ title }}
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-3xl sm:px-6 lg:px-8">
                <div class="bg-white shadow-sm sm:rounded-lg dark:bg-gray-800 border border-gray-200 dark:border-gray-700">
                    <div class="p-6 text-gray-900 dark:text-gray-100">
                        <form @submit.prevent="$emit('submitted')" class="space-y-5">
                            
                            <slot />

                            <div class="flex items-center gap-4">
                                <DangerButton
                                    v-if="cancelRoute"
                                    as="Link"
                                    :href="cancelRoute"
                                >
                                    {{ $t('Cancel') }}
                                </DangerButton>
                                <PrimaryButton :disabled="processing">
                                    {{ submitLabel || $t('Save') }}
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>

    <ConfirmationModal
        v-if="unsavedChanges"
        :show="unsavedChanges.showModal.value"
        :title="$t('Unsaved Changes')"
        :message="$t('You have unsaved changes. Are you sure you want to leave?')"
        :confirm-text="$t('Leave Page')"
        :cancel-text="$t('Stay on Page')"
        @close="unsavedChanges.cancelLeave"
        @confirm="unsavedChanges.confirmLeave"
    />
</template>
