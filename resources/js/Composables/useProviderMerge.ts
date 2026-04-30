import { ref } from 'vue';
import axios from 'axios';

export function useProviderMerge(editableResults) {
    const providerLinks = ref({});
    const showProviderMergeMenu = ref({});
    const providerSearchStates = ref({});

    const isPrimaryProvider = (rIdx) => {
        if (providerLinks.value[rIdx] !== undefined) return false;
        const r = editableResults.value[rIdx];
        return r._providerGroupId === rIdx;
    };

    const getMasterRIdx = (rIdx) => {
        if (providerLinks.value[rIdx] !== undefined) return providerLinks.value[rIdx];
        const r = editableResults.value[rIdx];
        if (r._providerGroupId !== rIdx) return r._providerGroupId;
        return null;
    };

    const getMasterName = (rIdx) => {
        const masterIdx = getMasterRIdx(rIdx);
        if (masterIdx === null) return null;
        return editableResults.value[masterIdx]?.extracted_provider?.name || `File ${masterIdx + 1}`;
    };

    const otherProviders = (rIdx) =>
        editableResults.value
            .map((r, i) => ({ rIdx: i, name: r.extracted_provider?.name, fileName: r.metadata?.fileName }))
            .filter(({ rIdx: i, name }) => i !== rIdx && isPrimaryProvider(i) && name?.trim());

    const mergeWithProvider = (secondaryRIdx, masterRIdx) => {
        providerLinks.value = { ...providerLinks.value, [secondaryRIdx]: masterRIdx };
        editableResults.value[secondaryRIdx].extracted_provider =
            editableResults.value[masterRIdx].extracted_provider;
        showProviderMergeMenu.value = { ...showProviderMergeMenu.value, [secondaryRIdx]: false };
    };

    const unmergeProvider = (rIdx) => {
        const original = editableResults.value[rIdx]._originalProvider;
        editableResults.value[rIdx].extracted_provider = { ...original };
        editableResults.value[rIdx]._providerGroupId = rIdx;
        const links = { ...providerLinks.value };
        delete links[rIdx];
        providerLinks.value = links;
    };

    const toggleMergeMenu = (rIdx) => {
        showProviderMergeMenu.value = {
            ...showProviderMergeMenu.value,
            [rIdx]: !showProviderMergeMenu.value[rIdx],
        };
    };

    const getProviderSearchState = (rIdx) => {
        if (!providerSearchStates.value[rIdx]) {
            providerSearchStates.value[rIdx] = {
                query: '',
                results: [],
                isSearching: false,
                searched: false,
                debounceTimer: null,
            };
        }
        return providerSearchStates.value[rIdx];
    };

    const searchDbProvidersQuery = async (rIdx) => {
        const state = getProviderSearchState(rIdx);
        const query = state.query.trim();

        if (query.length < 2) {
            state.results = [];
            state.searched = false;
            return;
        }

        state.isSearching = true;

        try {
            const { data } = await axios.get(route('import.search-providers'), {
                params: { q: query, limit: 10 },
            });
            state.results = data.providers ?? [];
            state.searched = true;
        } catch (e) {
            state.results = [];
            state.searched = true;
        } finally {
            state.isSearching = false;
        }
    };

    const onProviderSearchInput = (rIdx) => {
        const state = getProviderSearchState(rIdx);
        if (state.debounceTimer) clearTimeout(state.debounceTimer);
        state.debounceTimer = setTimeout(() => searchDbProvidersQuery(rIdx), 300);
    };

    const selectDbProvider = (rIdx, dbProvider) => {
        const result = editableResults.value[rIdx];
        result.extracted_provider = {
            ...result.extracted_provider,
            name: dbProvider.name ?? '',
            nif: dbProvider.nif ?? '',
            email: dbProvider.email ?? '',
            phone: dbProvider.phone ?? '',
            address: dbProvider.address ?? '',
            website: dbProvider.website ?? '',
            contact: dbProvider.notes ?? '',
        };
        result.existing_provider_id = dbProvider.id;

        const state = getProviderSearchState(rIdx);
        state.query = '';
        state.results = [];
        state.searched = false;

        showProviderMergeMenu.value = { ...showProviderMergeMenu.value, [rIdx]: false };
    };

    return {
        providerLinks,
        showProviderMergeMenu,
        isPrimaryProvider,
        getMasterRIdx,
        getMasterName,
        otherProviders,
        mergeWithProvider,
        unmergeProvider,
        toggleMergeMenu,
        getProviderSearchState,
        onProviderSearchInput,
        selectDbProvider,
    };
}
