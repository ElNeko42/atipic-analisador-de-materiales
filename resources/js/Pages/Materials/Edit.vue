<script setup>
import FormView from '@/Components/Forms/FormView.vue';
import FormGroup from '@/Components/Forms/FormGroup.vue';
import { useForm } from '@/Composables/useForm';
import { useUnsavedChanges } from '@/Composables/useUnsavedChanges';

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
    tags: Array.isArray(props.material.tags) ? props.material.tags.join(', ') : (props.material.tags ?? ''),
});

const unsavedChanges = useUnsavedChanges(form);

const submit = () => {
    form.put(route('materials.update', props.material.id));
};
</script>

<template>
    <FormView
        :title="$t('materials.edit')"
        :processing="form.processing"
        :cancel-route="route('materials.index')"
        :unsaved-changes="unsavedChanges"
        @submitted="submit"
    >
        <FormGroup
            id="name"
            :label="$t('materials.name')"
            v-model="form.name"
            :error="form.errors.name"
            required
            autofocus
        />

        <FormGroup
            id="model"
            :label="$t('materials.model')"
            v-model="form.model"
            :error="form.errors.model"
        />

        <FormGroup
            id="description"
            type="textarea"
            :label="$t('materials.description')"
            v-model="form.description"
            :error="form.errors.description"
        />

        <FormGroup
            id="color"
            :label="$t('materials.color')"
            v-model="form.color"
            :error="form.errors.color"
        />

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <FormGroup
                id="dimensions"
                :label="$t('materials.dimensions')"
                v-model="form.dimensions"
                :error="form.errors.dimensions"
            />

            <FormGroup
                id="unit"
                :label="$t('materials.unit')"
                v-model="form.unit"
                :error="form.errors.unit"
                required
            />
        </div>

        <FormGroup
            id="tags"
            type="textarea"
            :label="$t('materials.tags')"
            v-model="form.tags"
            :error="form.errors.tags"
            placeholder="tag1, tag2, tag3"
        />
    </FormView>
</template>
