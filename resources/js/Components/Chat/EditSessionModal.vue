<script setup>
import Modal from '@/Components/Modal.vue';
import TextInput from '@/Components/TextInput.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { ref, watch } from 'vue';
import { useTranslation } from '@/Composables/useTranslation';

const { __ } = useTranslation();

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    session: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close', 'confirm']);

const title = ref('');

watch(() => props.session, (session) => {
    if (session) {
        title.value = session.title || session.session_id;
    }
}, { immediate: true });

const confirm = () => {
    emit('confirm', title.value);
};
</script>

<template>
    <Modal :show="show" @close="emit('close')">
        <div class="p-6">
            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                {{ __('Edit Conversation Title') }}
            </h2>

            <div class="mt-4">
                <TextInput
                    v-model="title"
                    type="text"
                    class="mt-1 block w-full"
                    :placeholder="__('New Title')"
                    @keyup.enter="confirm"
                />
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <SecondaryButton @click="emit('close')">
                    {{ __('Cancel') }}
                </SecondaryButton>
                <PrimaryButton @click="confirm">
                    {{ __('Save') }}
                </PrimaryButton>
            </div>
        </div>
    </Modal>
</template>
