import { usePage } from '@inertiajs/vue3';

export function useTranslation() {
    const page = usePage();

    const __ = (key, replacements = {}) => {
        let translation = page.props.translations?.[key] || key;

        Object.keys(replacements).forEach(r => {
            translation = translation.replace(`:${r}`, replacements[r]);
        });

        return translation;
    };

    return { __ };
}
