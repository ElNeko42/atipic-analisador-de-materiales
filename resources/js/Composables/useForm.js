import { useForm as useInertiaForm } from '@inertiajs/vue3';
import { watch } from 'vue';

/**
 * Enhanced useForm that automatically clears errors when a field is modified.
 * 
 * @param {Object} data 
 * @returns {Object}
 */
export function useForm(data) {
    const form = useInertiaForm(data);

    // Watch each key for changes
    Object.keys(data).forEach((key) => {
        watch(
            () => form[key],
            () => {
                if (form.errors[key]) {
                    form.clearErrors(key);
                }
            }
        );
    });

    return form;
}
