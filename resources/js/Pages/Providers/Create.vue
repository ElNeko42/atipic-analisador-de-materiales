<script setup>
import FormView from '@/Components/Forms/FormView.vue';
import FormGroup from '@/Components/Forms/FormGroup.vue';
import { useForm } from '@/Composables/useForm';
import { useUnsavedChanges } from '@/Composables/useUnsavedChanges';

const form = useForm({
    name: '',
    address: '',
    nif: '',
    phone: '',
    email: '',
    website: '',
    notes: '',
});

const unsavedChanges = useUnsavedChanges(form);

const submit = () => {
    form.post(route('providers.store'));
};
</script>

<template>
    <FormView
        :title="$t('providers.add')"
        :processing="form.processing"
        :cancel-route="route('providers.index')"
        :unsaved-changes="unsavedChanges"
        @submitted="submit"
    >
        <FormGroup
            id="name"
            :label="$t('providers.name')"
            v-model="form.name"
            :error="form.errors.name"
            required
            autofocus
        />

        <FormGroup
            id="address"
            :label="$t('providers.address')"
            v-model="form.address"
            :error="form.errors.address"
        />

        <FormGroup
            id="nif"
            :label="$t('providers.nif')"
            v-model="form.nif"
            :error="form.errors.nif"
        />

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <FormGroup
                id="phone"
                :label="$t('providers.phone')"
                v-model="form.phone"
                :error="form.errors.phone"
            />
            <FormGroup
                id="email"
                type="email"
                :label="$t('providers.email')"
                v-model="form.email"
                :error="form.errors.email"
            />
        </div>

        <FormGroup
            id="website"
            :label="$t('providers.website')"
            v-model="form.website"
            :error="form.errors.website"
        />

        <FormGroup
            id="notes"
            type="textarea"
            :label="$t('providers.notes')"
            v-model="form.notes"
            :error="form.errors.notes"
        />
    </FormView>
</template>
