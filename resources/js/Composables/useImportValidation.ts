import { ref } from 'vue';

export function useImportValidation(editableResults, isPrimaryProvider) {
    const errors = ref({});

    const hasError = (key) => !!errors.value[key];

    const fieldClass = (key, base) => {
        if (!hasError(key)) return base;
        return base + ' !border-red-400 dark:!border-red-500 !ring-red-400/20';
    };

    const clearError = (key) => {
        if (errors.value[key]) {
            delete errors.value[key];
            errors.value = { ...errors.value };
        }
    };

    const validate = () => {
        const errs = {};

        editableResults.value.forEach((result, rIdx) => {
            if (isPrimaryProvider(rIdx) && !result.extracted_provider?.name?.trim()) {
                errs[`r${rIdx}.prov.name`] = 'Required';
            }

            result.materials.forEach((mat, mIdx) => {
                const key = `r${rIdx}.m${mIdx}`;

                if (!mat.name?.trim()) {
                    errs[`${key}.name`] = 'Required';
                }

                const action = mat.action;

                if ((action === 'link' || action === 'search') && !mat.selected_match) {
                    errs[`${key}.match`] = 'Select a material';
                }

                if (action === 'create' && !mat.selected_match) {
                    const hasName = mat.proposed_name?.trim() || mat.name?.trim() || mat.provider_description?.trim();
                    if (!hasName) {
                        errs[`${key}.proposed_name`] = 'Required';
                    }
                }
            });
        });

        errors.value = errs;

        if (Object.keys(errs).length > 0) {
            const firstKey = Object.keys(errs)[0];
            const el = document.querySelector(`[data-field="${firstKey}"]`);
            if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        return Object.keys(errs).length === 0;
    };

    const applyServerErrors = (laravelErrors) => {
        const mapped = {};

        Object.keys(laravelErrors || {}).forEach(key => {
            let m;

            m = key.match(/^results\.(\d+)\.proveedor_extraido/);
            if (m) { mapped[`r${m[1]}.prov.name`] = 'Required'; return; }

            m = key.match(/^results\.(\d+)\.productos\.(\d+)\.nombre/);
            if (m) { mapped[`r${m[1]}.m${m[2]}.name`] = 'Required'; return; }

            m = key.match(/^results\.(\d+)\.productos\.(\d+)\.nombre_propuesto/);
            if (m) { mapped[`r${m[1]}.m${m[2]}.proposed_name`] = 'Required'; return; }

            m = key.match(/^results\.(\d+)\.productos\.(\d+)\.(match|selected_match)/);
            if (m) { mapped[`r${m[1]}.m${m[2]}.match`] = 'Required'; return; }
        });

        errors.value = { ...errors.value, ...mapped };

        const firstKey = Object.keys(mapped)[0];
        if (firstKey) {
            const el = document.querySelector(`[data-field="${firstKey}"]`);
            if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    };

    return {
        errors,
        hasError,
        fieldClass,
        clearError,
        validate,
        applyServerErrors,
    };
}
