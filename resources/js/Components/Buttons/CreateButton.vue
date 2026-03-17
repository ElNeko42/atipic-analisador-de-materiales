<script setup>
import { Plus } from 'lucide-vue-next';
import PrimaryButton from '@/Components/Buttons/PrimaryButton.vue';

defineProps({
    href: {
        type: String,
        required: true,
    },
    label: {
        type: String,
        required: true,
    },
});
</script>

<template>
    <PrimaryButton
        as="Link"
        :href="href"
    >
        <Plus class="-ml-1 mr-1.5 h-4 w-4" />
        {{ label }}
    </PrimaryButton>
</template>
