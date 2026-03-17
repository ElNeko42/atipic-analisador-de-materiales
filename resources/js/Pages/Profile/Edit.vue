<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FormGroup from '@/Components/Forms/FormGroup.vue';
import PrimaryButton from '@/Components/Buttons/PrimaryButton.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { useForm } from '@/Composables/useForm';
import { ref } from 'vue';

const props = defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const user = usePage().props.auth.user;

// Profile Information Form
const profileForm = useForm({
    name: user.name,
    email: user.email,
});

// Password Update Form
const passwordInput = ref(null);
const currentPasswordInput = ref(null);

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const updatePassword = () => {
    passwordForm.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
        onError: () => {
            if (passwordForm.errors.password) {
                passwordForm.reset('password', 'password_confirmation');
                passwordInput.value.focus();
            }
            if (passwordForm.errors.current_password) {
                passwordForm.reset('current_password');
                currentPasswordInput.value.focus();
            }
        },
    });
};
</script>

<template>
    <Head :title="$t('Profile')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ $t('Profile') }}
            </h2>
        </template>

        <div class="p-6">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                <!-- Update Profile Information -->
                <div class="bg-white dark:bg-gray-800 p-4 shadow sm:rounded-lg sm:p-8">
                    <section class="max-w-xl">
                        <header>
                            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                                {{ $t('Update Profile Information') }}
                            </h2>

                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                {{ $t("Update your account's profile information and email address.") }}
                            </p>
                        </header>

                        <form
                            @submit.prevent="profileForm.patch(route('profile.update'))"
                            class="mt-6 space-y-6"
                        >
                            <FormGroup
                                id="name"
                                :label="$t('Name')"
                                v-model="profileForm.name"
                                :error="profileForm.errors.name"
                                required
                                autofocus
                                autocomplete="off"
                            />

                            <FormGroup
                                id="email"
                                type="email"
                                :label="$t('Email')"
                                v-model="profileForm.email"
                                :error="profileForm.errors.email"
                                required
                                autocomplete="off"
                            />

                            <div v-if="mustVerifyEmail && user.email_verified_at === null">
                                <p class="mt-2 text-sm text-gray-800 dark:text-gray-200">
                                    {{ $t('Your email address is unverified.') }}
                                    <Link
                                        :href="route('verification.send')"
                                        method="post"
                                        as="button"
                                        class="rounded-md text-sm text-gray-600 dark:text-gray-400 underline hover:text-gray-900 dark:hover:text-gray-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                                    >
                                        {{ $t('Click here to re-send the verification email.') }}
                                    </Link>
                                </p>

                                <div
                                    v-show="status === 'verification-link-sent'"
                                    class="mt-2 text-sm font-medium text-green-600 dark:text-green-400"
                                >
                                    {{ $t('A new verification link has been sent to your email address.') }}
                                </div>
                            </div>

                            <div class="flex items-center gap-4">
                                <PrimaryButton :disabled="profileForm.processing">{{ $t('Save') }}</PrimaryButton>

                                <Transition
                                    enter-active-class="transition ease-in-out"
                                    enter-from-class="opacity-0"
                                    leave-active-class="transition ease-in-out"
                                    leave-to-class="opacity-0"
                                >
                                    <p
                                        v-if="profileForm.recentlySuccessful"
                                        class="text-sm text-gray-600 dark:text-gray-400"
                                    >
                                        {{ $t('Saved.') }}
                                    </p>
                                </Transition>
                            </div>
                        </form>
                    </section>
                </div>

                <!-- Update Password -->
                <div class="bg-white dark:bg-gray-800 p-4 shadow sm:rounded-lg sm:p-8">
                    <section class="max-w-xl">
                        <header>
                            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                                {{ $t('Update Password') }}
                            </h2>

                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                {{ $t('Ensure your account is using a long, random password to stay secure.') }}
                            </p>
                        </header>

                        <form @submit.prevent="updatePassword" class="mt-6 space-y-6">
                            <FormGroup
                                id="current_password"
                                ref="currentPasswordInput"
                                :label="$t('Current Password')"
                                v-model="passwordForm.current_password"
                                :error="passwordForm.errors.current_password"
                                type="password"
                                autocomplete="new-password"
                            />

                            <FormGroup
                                id="password"
                                ref="passwordInput"
                                :label="$t('New Password')"
                                v-model="passwordForm.password"
                                :error="passwordForm.errors.password"
                                type="password"
                                autocomplete="new-password"
                            />

                            <FormGroup
                                id="password_confirmation"
                                :label="$t('Confirm Password')"
                                v-model="passwordForm.password_confirmation"
                                :error="passwordForm.errors.password_confirmation"
                                type="password"
                                autocomplete="new-password"
                            />

                            <div class="flex items-center gap-4">
                                <PrimaryButton :disabled="passwordForm.processing">{{ $t('Save') }}</PrimaryButton>

                                <Transition
                                    enter-active-class="transition ease-in-out"
                                    enter-from-class="opacity-0"
                                    leave-active-class="transition ease-in-out"
                                    leave-to-class="opacity-0"
                                >
                                    <p
                                        v-if="passwordForm.recentlySuccessful"
                                        class="text-sm text-gray-600 dark:text-gray-400"
                                    >
                                        {{ $t('Saved.') }}
                                    </p>
                                </Transition>
                            </div>
                        </form>
                    </section>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
