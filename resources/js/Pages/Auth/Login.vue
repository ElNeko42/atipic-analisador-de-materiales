<script setup>
import Checkbox from '@/Components/Forms/Checkbox.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import FormGroup from '@/Components/Forms/FormGroup.vue';
import PrimaryButton from '@/Components/Buttons/PrimaryButton.vue';
import { Head, Link } from '@inertiajs/vue3';
import { useForm } from '@/Composables/useForm';

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head :title="$t('Log In')" />

        <div v-if="status" class="mb-4 text-sm font-medium text-green-600">
            {{ status }}
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <FormGroup
                id="email"
                type="email"
                :label="$t('Email')"
                v-model="form.email"
                :error="form.errors.email"
                required
                autofocus
                autocomplete="username"
            />

            <FormGroup
                id="password"
                type="password"
                :label="$t('Password')"
                v-model="form.password"
                :error="form.errors.password"
                required
                autocomplete="current-password"
            />

            <div class="block">
                <label class="flex items-center">
                    <Checkbox name="remember" v-model:checked="form.remember" />
                    <span class="ms-2 text-sm text-gray-600 dark:text-gray-400"
                        >{{ $t('Remember me') }}</span
                    >
                </label>
            </div>

            <div class="flex items-center justify-end">
                <Link
                    v-if="canResetPassword"
                    :href="route('password.request')"
                    class="rounded-md text-sm text-gray-600 dark:text-gray-400 underline hover:text-gray-900 dark:hover:text-gray-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                >
                    {{ $t('Forgot your password?') }}
                </Link>

                <PrimaryButton
                    class="ms-4"
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    {{ $t('Log In') }}
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
