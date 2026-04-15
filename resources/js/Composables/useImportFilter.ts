import { computed } from 'vue';

export function useImportFilter(editableResults, searchFilter) {
    const activeFilter = computed(() => searchFilter?.value?.trim() || '');

    const normalize = (str) =>
        (str || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

    const matchesFilter = (mat, result) => {
        if (!activeFilter.value) return true;
        const q = normalize(activeFilter.value);
        const inMaterial = normalize(mat.name).includes(q)
            || normalize(mat.proposed_name).includes(q)
            || normalize(mat.provider_description).includes(q);
        const inProvider = normalize(result?.extracted_provider?.name).includes(q);
        return inMaterial || inProvider;
    };

    const filteredRegisteredMaterials = (result) =>
        result.materials.filter(m => m.original_match && matchesFilter(m, result));

    const filteredNewMaterials = (result) =>
        result.materials.filter(m => !m.original_match && matchesFilter(m, result));

    const filteredTotal = computed(() =>
        editableResults.value.reduce(
            (sum, r) => sum + r.materials.filter(m => matchesFilter(m, r)).length,
            0
        )
    );

    const filteredResults = computed(() => {
        if (!activeFilter.value) return editableResults.value.map((r, i) => ({ result: r, rIdx: i }));
        return editableResults.value
            .map((r, i) => ({ result: r, rIdx: i }))
            .filter(({ result: r }) => {
                const providerMatch = normalize(r.extracted_provider?.name).includes(normalize(activeFilter.value));
                const anyMaterial = r.materials.some(m => matchesFilter(m, r));
                return providerMatch || anyMaterial;
            });
    });

    return {
        activeFilter,
        matchesFilter,
        filteredRegisteredMaterials,
        filteredNewMaterials,
        filteredTotal,
        filteredResults,
    };
}
