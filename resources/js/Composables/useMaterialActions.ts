import { ref } from 'vue';
import axios from 'axios';

export function useMaterialActions(editableResults) {
    const searchStates = ref({});
    const matchEditMode = ref({});
    const matchEditOriginal = ref({});

    const getSearchState = (rIdx, mIdx) => {
        const key = `${rIdx}_${mIdx}`;
        if (!searchStates.value[key]) {
            searchStates.value[key] = {
                query: '',
                results: [],
                isSearching: false,
                showDropdown: false,
                debounceTimer: null,
            };
        }
        return searchStates.value[key];
    };

    const searchMaterialsQuery = async (rIdx, mIdx) => {
        const state = getSearchState(rIdx, mIdx);
        const query = state.query.trim();

        if (query.length < 2) {
            state.results = [];
            state.showDropdown = false;
            return;
        }

        state.isSearching = true;

        try {
            const { data } = await axios.get(route('import.search-materials'), {
                params: { q: query, limit: 10 },
            });
            state.results = data.materials ?? [];
            state.showDropdown = true;
        } catch (e) {
            state.results = [];
            state.showDropdown = true;
        } finally {
            state.isSearching = false;
        }
    };

    const onSearchInput = (rIdx, mIdx) => {
        const state = getSearchState(rIdx, mIdx);
        if (state.debounceTimer) clearTimeout(state.debounceTimer);
        state.debounceTimer = setTimeout(() => searchMaterialsQuery(rIdx, mIdx), 300);
    };

    const selectMaterial = (rIdx, mIdx, material) => {
        const mat = editableResults.value[rIdx].materials[mIdx];
        mat.selected_match = material.id;
        mat.selected_match_name = material.name + (material.model ? ` (${material.model})` : '');
        mat.has_match = true;
        mat.action = 'link';

        if (!mat.catalog_matches) mat.catalog_matches = [];
        if (!mat.catalog_matches.some(m => m.id === material.id)) {
            mat.catalog_matches.unshift(material);
        }

        const state = getSearchState(rIdx, mIdx);
        state.showDropdown = false;
        state.query = '';
        state.results = [];

        if (matchEditMode.value[`${rIdx}_${mIdx}`]) {
            matchEditMode.value[`${rIdx}_${mIdx}`] = false;
        }
    };

    const clearLink = (rIdx, mIdx) => {
        const mat = editableResults.value[rIdx].materials[mIdx];
        mat.selected_match = null;
        mat.selected_match_name = null;
        mat.has_match = false;
        mat.action = 'create';

        const state = getSearchState(rIdx, mIdx);
        state.query = '';
        state.results = [];
        state.showDropdown = false;
    };

    const closeDropdown = (rIdx, mIdx) => {
        setTimeout(() => {
            const state = getSearchState(rIdx, mIdx);
            state.showDropdown = false;
        }, 200);
    };

    const relinkMaterial = (rIdx, mIdx, matchId, matchName) => {
        const mat = editableResults.value[rIdx].materials[mIdx];
        mat.has_match = true;
        mat.action = 'link';
        mat.selected_match = matchId;
        mat.selected_match_name = matchName;
    };

    const isEditingMatch = (rIdx, mIdx) => !!matchEditMode.value[`${rIdx}_${mIdx}`];

    const startEditMatch = (rIdx, mIdx) => {
        const key = `${rIdx}_${mIdx}`;
        const mat = editableResults.value[rIdx].materials[mIdx];
        matchEditOriginal.value[key] = {
            selected_match: mat.selected_match,
            selected_match_name: mat.selected_match_name,
        };
        matchEditMode.value[key] = true;
        const state = getSearchState(rIdx, mIdx);
        state.query = '';
        state.results = [];
        state.showDropdown = false;
    };

    const cancelEditMatch = (rIdx, mIdx) => {
        const key = `${rIdx}_${mIdx}`;
        const original = matchEditOriginal.value[key];
        if (original) {
            const mat = editableResults.value[rIdx].materials[mIdx];
            mat.selected_match = original.selected_match;
            mat.selected_match_name = original.selected_match_name;
            mat.has_match = true;
            mat.action = 'link';
        }
        matchEditMode.value[key] = false;
        const state = getSearchState(rIdx, mIdx);
        state.showDropdown = false;
        state.query = '';
        state.results = [];
    };

    const selectMatchFromSuggestions = (rIdx, mIdx, match) => {
        relinkMaterial(rIdx, mIdx, match.id, match.name + (match.model ? ` (${match.model})` : ''));
        matchEditMode.value[`${rIdx}_${mIdx}`] = false;
        const state = getSearchState(rIdx, mIdx);
        state.showDropdown = false;
        state.query = '';
        state.results = [];
    };

    const setAsNewMaterial = (rIdx, mIdx) => {
        const mat = editableResults.value[rIdx].materials[mIdx];
        mat.action = 'create';
        mat.selected_match = null;
        mat.selected_match_name = null;
        mat.has_match = false;
        matchEditMode.value[`${rIdx}_${mIdx}`] = false;
    };

    const revertToMatch = (rIdx, mIdx) => {
        const mat = editableResults.value[rIdx].materials[mIdx];
        mat.action = 'link';
        mat.has_match = true;
        if (mat.catalog_matches?.length) {
            mat.selected_match = mat.catalog_matches[0].id;
            mat.selected_match_name = mat.catalog_matches[0].name + (mat.catalog_matches[0].model ? ` (${mat.catalog_matches[0].model})` : '');
        }
    };

    return {
        getSearchState,
        onSearchInput,
        selectMaterial,
        clearLink,
        closeDropdown,
        relinkMaterial,
        matchEditMode,
        isEditingMatch,
        startEditMatch,
        cancelEditMatch,
        selectMatchFromSuggestions,
        setAsNewMaterial,
        revertToMatch,
    };
}
