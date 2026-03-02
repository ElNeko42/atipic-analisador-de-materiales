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
    provider: {
        type: Object,
        required: true,
    },
});

const form = useForm({
    name: props.provider.name,
    address: props.provider.address,
    nif: props.provider.nif,
    phone: props.provider.phone,
    email: props.provider.email,
    website: props.provider.website,
    notes: props.provider.notes,
});

const { showModal, confirmLeave, cancelLeave } = useUnsavedChanges(form);

const submit = () => {
    form.patch(route('provider.update', props.provider.id));
};
</script>

<template>
    <Head :title="__('Edit Provider')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ __('Edit Provider') }}: {{ provider.name }}
            </h2>
        </template>

        <div class="w-full">
            <div class="overflow-hidden bg-white dark:bg-gray-800 shadow-sm rounded-lg max-w-2xl mx-auto border border-gray-200 dark:border-gray-700">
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

                            <div>
                                <InputLabel for="address" :value="__('Address')" />
                                <TextInput
                                    id="address"
                                    type="text"
                                    class="mt-1 block w-full"
                                    v-model="form.address"
                                />
                                <InputError class="mt-2" :message="form.errors.address" />
                            </div>

                            <div>
                                <InputLabel for="nif" :value="__('NIF')" />
                                <TextInput
                                    id="nif"
                                    type="text"
                                    class="mt-1 block w-full"
                                    v-model="form.nif"
                                />
                                <InputError class="mt-2" :message="form.errors.nif" />
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <InputLabel for="phone" :value="__('Phone')" />
                                    <TextInput
                                        id="phone"
                                        type="text"
                                        class="mt-1 block w-full"
                                        v-model="form.phone"
                                    />
                                    <InputError class="mt-2" :message="form.errors.phone" />
                                </div>
                                <div>
                                    <InputLabel for="email" :value="__('Email')" />
                                    <TextInput
                                        id="email"
                                        type="email"
                                        class="mt-1 block w-full"
                                        v-model="form.email"
                                    />
                                    <InputError class="mt-2" :message="form.errors.email" />
                                </div>
                            </div>

                            <div>
                                <InputLabel for="website" :value="__('Website')" />
                                <TextInput
                                    id="website"
                                    type="text"
                                    class="mt-1 block w-full"
                                    v-model="form.website"
                                />
                                <InputError class="mt-2" :message="form.errors.website" />
                            </div>

                            <div>
                                <InputLabel for="notes" :value="__('Notes')" />
                                <TextAreaInput
                                    id="notes"
                                    class="mt-1 block w-full"
                                    v-model="form.notes"
                                    rows="4"
                                />
                                <InputError class="mt-2" :message="form.errors.notes" />
                            </div>

                            <div class="flex items-center justify-end gap-4">
                                <Link
                                    :href="route('provider.index')"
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
    </AuthenticatedLayout>

    <ConfirmationModal
        :show="showModal"
        :title="__('Unsaved Changes')"
        :message="__('You have unsaved changes. Are you sure you want to leave?')"
        :confirm-text="__('Leave Page')"
        :cancel-text="__('Stay on Page')"
        @close="cancelLeave"
        @confirm="confirmLeave"
    />
</template>
