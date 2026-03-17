<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import FormGroup from '@/Components/Forms/FormGroup.vue';
import PrimaryButton from '@/Components/Buttons/PrimaryButton.vue';
import { Head } from '@inertiajs/vue3';
import { useForm } from '@/Composables/useForm';

const form = useForm({
    password: '',
});

const submit = () => {
    form.post(route('password.confirm'), {
        onFinish: () => form.reset(),
    });
};
</script>

<template>
    <GuestLayout>
        <Head :title="$t('Confirm Password')" />

        <div class="mb-4 text-sm text-gray-600 dark:text-gray-400">
            {{ $t('This is a secure area of the application. Please confirm your password before continuing.') }}
        </div>

        <form @submit.prevent="submit">
            <FormGroup
                id="password"
                type="password"
                :label="$t('Password')"
                v-model="form.password"
                :error="form.errors.password"
                required
                autocomplete="current-password"
                autofocus
            />

            <div class="mt-4 flex justify-end">
                <PrimaryButton
                    class="ms-4"
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    {{ $t('Confirm') }}
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
