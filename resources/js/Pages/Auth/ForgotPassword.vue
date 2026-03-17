<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import FormGroup from '@/Components/Forms/FormGroup.vue';
import PrimaryButton from '@/Components/Buttons/PrimaryButton.vue';
import SecondaryButton from '@/Components/Buttons/SecondaryButton.vue';
import { Head, Link } from '@inertiajs/vue3';
import { useForm } from '@/Composables/useForm';

defineProps({
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <GuestLayout>
        <Head :title="$t('Forgot Password')" />

        <div class="mb-4 text-sm text-gray-600 dark:text-gray-400">
            {{ $t('Forgot your password? No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.') }}
        </div>

        <div
            v-if="status"
            class="mb-4 text-sm font-medium text-green-600 dark:text-green-400"
        >
            {{ status }}
        </div>

        <form @submit.prevent="submit">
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

            <div class="mt-4 flex items-center justify-end">
                <PrimaryButton
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    {{ $t('Email Password Reset Link') }}
                </PrimaryButton>
            </div>
        </form>

        <div class="mt-8 pt-6 border-t border-gray-100 dark:border-gray-800 flex justify-center">
            <Link :href="route('login')">
                <SecondaryButton>
                    {{ $t('Back to Login') }}
                </SecondaryButton>
            </Link>
        </div>
    </GuestLayout>
</template>
