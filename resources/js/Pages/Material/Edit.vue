<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
    material: {
        type: Object,
        required: true,
    },
});

const page = usePage();
const __ = (key) => page.props.translations[key] || key;

const form = useForm({
    name: props.material.name || '',
    model: props.material.model || '',
    reference: props.material.reference || '',
    dimensions: props.material.dimensions || '',
    unit: props.material.unit || 'ud.',
    description: props.material.description || '',
    tags: props.material.tags ? props.material.tags.join(', ') : '',
});

const submit = () => {
    form.put(route('material.update', props.material.id));
};
</script>

<template>
    <Head :title="__('Edit Material')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ __('Edit Material') }}
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="overflow-hidden bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg max-w-2xl mx-auto">
                    <div class="p-6 text-gray-900 dark:text-gray-100">
                        <form @submit.prevent="submit" class="mt-6 space-y-6">
                            <div>
                                <InputLabel for="name" :value="__('Name')" />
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

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <InputLabel for="model" :value="__('Model')" />
                                    <TextInput
                                        id="model"
                                        type="text"
                                        class="mt-1 block w-full"
                                        v-model="form.model"
                                    />
                                    <InputError class="mt-2" :message="form.errors.model" />
                                </div>

                                <div>
                                    <InputLabel for="reference" :value="__('Reference')" />
                                    <TextInput
                                        id="reference"
                                        type="text"
                                        class="mt-1 block w-full"
                                        v-model="form.reference"
                                    />
                                    <InputError class="mt-2" :message="form.errors.reference" />
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <InputLabel for="dimensions" :value="__('Dimensions')" />
                                    <TextInput
                                        id="dimensions"
                                        type="text"
                                        class="mt-1 block w-full"
                                        v-model="form.dimensions"
                                    />
                                    <InputError class="mt-2" :message="form.errors.dimensions" />
                                </div>

                                <div>
                                    <InputLabel for="unit" :value="__('Unit')" />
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
                                <InputLabel for="tags" :value="__('Tags (comma separated)')" />
                                <TextInput
                                    id="tags"
                                    type="text"
                                    class="mt-1 block w-full"
                                    v-model="form.tags"
                                    placeholder="tag1, tag2, tag3"
                                />
                                <InputError class="mt-2" :message="form.errors.tags" />
                            </div>

                            <div>
                                <InputLabel for="description" :value="__('Description')" />
                                <textarea
                                    id="description"
                                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                                    v-model="form.description"
                                    rows="4"
                                ></textarea>
                                <InputError class="mt-2" :message="form.errors.description" />
                            </div>

                            <div class="flex items-center justify-end gap-4">
                                <Link
                                    :href="route('material.index')"
                                    class="inline-flex items-center rounded-md border border-transparent bg-red-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-red-500 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 active:bg-red-700 dark:focus:ring-offset-gray-800 cursor-pointer"
                                >
                                    {{ __('Cancel') }}
                                </Link>
                                <PrimaryButton :disabled="form.processing">{{ __('Save') }}</PrimaryButton>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
