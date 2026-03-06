<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import TextAreaInput from '@/Components/TextAreaInput.vue';
import { Head, Link } from '@inertiajs/vue3';
import { useForm } from '@/Composables/useForm';
import { useUnsavedChanges } from '@/Composables/useUnsavedChanges';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';

const props = defineProps({
    material: {
        type: Object,
        required: true,
    },
});

const form = useForm({
    name: props.material.name || '',
    model: props.material.model || '',
    description: props.material.description || '',
    color: props.material.color || '',
    dimensions: props.material.dimensions || '',
    unit: props.material.unit || 'ud.',
    tags: props.material.tags ? props.material.tags.join(', ') : '',
});

const { showModal, confirmLeave, cancelLeave } = useUnsavedChanges(form);

const submit = () => {
    form.put(route('materials.update', props.material.id));
};
</script>

<template>
    <Head :title="$t('materials.edit')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ $t('materials.edit') }}
            </h2>
        </template>

        <div class="p-6">
            <div class="overflow-hidden bg-white dark:bg-gray-800 shadow-sm rounded-lg max-w-2xl mx-auto border border-gray-200 dark:border-gray-700">
                    <div class="p-6 text-gray-900 dark:text-gray-100">
                        <form @submit.prevent="submit" class="mt-6 space-y-6">
                            <div>
                                <InputLabel for="name" :value="$t('materials.name')" />
                                <TextInput
                                    id="name"
                                    type="text"
                                    class="mt-1 block w-full"
                                    v-model="form.name"
                                    required
                                    autofocus
                                />
                                <InputError class="mt-2" :message="form.errors.name" />
                            </div>

                            <div>
                                <InputLabel for="model" :value="$t('materials.model')" />
                                <TextInput
                                    id="model"
                                    type="text"
                                    class="mt-1 block w-full"
                                    v-model="form.model"
                                />
                                <InputError class="mt-2" :message="form.errors.model" />
                            </div>

                            <div>
                                <InputLabel for="description" :value="$t('materials.description')" />
                                <TextAreaInput
                                    id="description"
                                    class="mt-1 block w-full"
                                    v-model="form.description"
                                    rows="4"
                                />
                                <InputError class="mt-2" :message="form.errors.description" />
                            </div>

                            <div>
                                <InputLabel for="color" :value="$t('materials.color')" />
                                <TextInput
                                    id="color"
                                    type="text"
                                    class="mt-1 block w-full"
                                    v-model="form.color"
                                />
                                <InputError class="mt-2" :message="form.errors.color" />
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <InputLabel for="dimensions" :value="$t('materials.dimensions')" />
                                    <TextInput
                                        id="dimensions"
                                        type="text"
                                        class="mt-1 block w-full"
                                        v-model="form.dimensions"
                                    />
                                    <InputError class="mt-2" :message="form.errors.dimensions" />
                                </div>

                                <div>
                                    <InputLabel for="unit" :value="$t('materials.unit')" />
                                    <TextInput
                                        id="unit"
                                        type="text"
                                        class="mt-1 block w-full"
                                        v-model="form.unit"
                                        required
                                    />
                                    <InputError class="mt-2" :message="form.errors.unit" />
                                </div>
                            </div>

                            <div>
                                <InputLabel for="tags" :value="$t('materials.tags')" />
                                <TextAreaInput
                                    id="tags"
                                    class="mt-1 block w-full"
                                    v-model="form.tags"
                                    placeholder="tag1, tag2, tag3"
                                    rows="2"
                                />
                                <InputError class="mt-2" :message="form.errors.tags" />
                            </div>

                            <div class="flex items-center justify-end gap-4">
                                <Link
                                    :href="route('materials.index')"
                                    class="inline-flex items-center rounded-md border border-transparent bg-red-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-red-500 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 active:bg-red-700 dark:focus:ring-offset-gray-800 cursor-pointer"
                                >
                                    {{ $t('Cancel') }}
                                </Link>
                                <PrimaryButton :disabled="form.processing">{{ $t('Save') }}</PrimaryButton>
                            </div>
                        </form>
                    </div>
                </div>
        </div>
    </AuthenticatedLayout>

    <ConfirmationModal
        :show="showModal"
        :title="$t('Unsaved Changes')"
        :message="$t('You have unsaved changes. Are you sure you want to leave?')"
        :confirm-text="$t('Leave Page')"
        :cancel-text="$t('Stay on Page')"
        @close="cancelLeave"
        @confirm="confirmLeave"
    />
</template>
