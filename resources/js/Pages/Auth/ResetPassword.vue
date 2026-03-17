<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import FormGroup from '@/Components/Forms/FormGroup.vue';
import PrimaryButton from '@/Components/Buttons/PrimaryButton.vue';
import { Head } from '@inertiajs/vue3';
import { useForm } from '@/Composables/useForm';

const props = defineProps({
    email: {
        type: String,
        required: true,
    },
    token: {
        type: String,
        required: true,
    },
});

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('password.store'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head :title="$t('Reset Password')" />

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
                autocomplete="new-password"
            />

            <FormGroup
                id="password_confirmation"
                type="password"
                :label="$t('Confirm Password')"
                v-model="form.password_confirmation"
                :error="form.errors.password_confirmation"
                required
                autocomplete="new-password"
            />

            <div class="mt-4 flex items-center justify-end">
                <PrimaryButton
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    {{ $t('Reset Password') }}
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
