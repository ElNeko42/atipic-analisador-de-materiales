<script setup>
import Modal from '@/Components/Modal.vue';
import TextInput from '@/Components/Forms/TextInput.vue';
import SecondaryButton from '@/Components/Buttons/SecondaryButton.vue';
import PrimaryButton from '@/Components/Buttons/PrimaryButton.vue';
import { ref, watch } from 'vue';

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
                {{ $t('Edit Conversation Title') }}
            </h2>

            <div class="mt-4">
                <TextInput
                    v-model="title"
                    type="text"
                    class="mt-1 block w-full"
                    :placeholder="$t('New Title')"
                    @keyup.enter="confirm"
                />
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <SecondaryButton @click="emit('close')">
                    {{ $t('Cancel') }}
                </SecondaryButton>
                <PrimaryButton @click="confirm">
                    {{ $t('Save') }}
                </PrimaryButton>
            </div>
        </div>
    </Modal>
</template>
