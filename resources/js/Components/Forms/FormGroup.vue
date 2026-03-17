<script setup>
import { computed, useSlots, ref } from 'vue';
import InputLabel from './InputLabel.vue';
import InputError from './InputError.vue';
import TextInput from './TextInput.vue';
import TextAreaInput from './TextAreaInput.vue';

const slots = useSlots();
const inputRef = ref(null);

defineExpose({
    input: inputRef,
});

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    label: {
        type: String,
    },
    labelClass: {
        type: String,
        default: '',
    },
    error: {
        type: String,
    },
    type: {
        type: String,
        default: 'text',
    },
    modelValue: {
        any: true,
    },
    options: {
        any: true,
    },
    placeholder: {
        type: String,
    },
    required: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    autofocus: {
        type: Boolean,
        default: false,
    },
    autocomplete: {
        type: String,
    },
    multiple: {
        type: Boolean,
        default: false,
    },
    searchable: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:modelValue']);

// Creamos una propiedad computada que actúe como proxy para el v-model
const proxyValue = computed({
    get: () => props.modelValue,
    set: (val) => emit('update:modelValue', val),
});
</script>

<template>
    <div class="space-y-1">
        <InputLabel v-if="label" :for="id" :value="label" :required="required" :class="labelClass" />
        
        <!-- Si hay contenido en el slot, lo usamos (para casos especiales) -->
        <slot v-if="slots.default" />

        <!-- Si no hay slot, generamos el input automáticamente según el 'type' -->
        <template v-else>
            <!-- Textarea -->
            <TextAreaInput
                v-if="type === 'textarea'"
                ref="inputRef"
                :id="id"
                v-model="proxyValue"
                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"
                :placeholder="placeholder"
                :disabled="disabled"
                :required="required"
                rows="3"
            ></TextAreaInput>

            <!-- Inputs estándar mediados por TextInput (text, email, number, password, date...) -->
            <TextInput
                v-else
                ref="inputRef"
                :id="id"
                :type="type"
                v-model="proxyValue"
                class="mt-1 block w-full"
                :placeholder="placeholder"
                :required="required"
                :disabled="disabled"
                :autofocus="autofocus"
                :autocomplete="autocomplete"
            />
        </template>

        <InputError v-if="error" class="mt-2" :message="error" />
    </div>
</template>

