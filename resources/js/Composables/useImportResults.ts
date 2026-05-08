import { ref, computed } from 'vue';

export const inputClass = 'w-full min-w-0 h-8 px-2.5 text-sm rounded-lg border border-slate-300 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-400/60 outline-none transition-all';
export const inputSmClass = 'w-full min-w-0 h-8 px-2 text-sm text-right rounded-lg border border-slate-300 dark:border-white/10 bg-white dark:bg-white/5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500/30 outline-none transition-all tabular-nums';
export const unitOptions = ['ud', 'metro', 'm2', 'm3', 'kg', 'g', 'l', 'ml', 'cm', 'mm', 'rollo', 'caja', 'palet', 'saco', 'bobina', 'bote', 'par', 'micro', 'pack', 'set', 'otro'];

const unitAliases: Record<string, string> = {
    'm²': 'm2',
    'm³': 'm3',
    'mt': 'metro',
    'mts': 'metro',
    'metros': 'metro',
    'unidad': 'ud',
    'unidades': 'ud',
    'uds': 'ud',
    'litro': 'l',
    'litros': 'l',
    'kilo': 'kg',
    'kilos': 'kg',
    'gramo': 'g',
    'gramos': 'g',
    'mililitro': 'ml',
    'mililitros': 'ml',
    'rollos': 'rollo',
    'cajas': 'caja',
    'palets': 'palet',
    'sacos': 'saco',
    'bobinas': 'bobina',
    'botes': 'bote',
    'pares': 'par',
    'packs': 'pack',
    'sets': 'set',
};

export const normalizeUnit = (raw: string | null | undefined): string => {
    if (!raw) return 'ud';
    const trimmed = raw.trim();
    const lower = trimmed.toLowerCase();
    if (unitOptions.includes(trimmed)) return trimmed;
    if (unitOptions.includes(lower)) return lower;
    if (unitAliases[trimmed]) return unitAliases[trimmed];
    if (unitAliases[lower]) return unitAliases[lower];
    return 'ud';
};

const round2 = (v: number) => Math.round(v * 100) / 100;

const computeTotal = (price: number, quantity: number, discount: number) =>
    round2((price || 0) * (quantity || 0) * (1 - (discount || 0) / 100));

export function useImportResults(props) {
    const editableResults = ref(
        (() => {
            const items = props.results.map((r, i) => ({
                ...r,
                expanded: true,
                extracted_provider: { ...r.extracted_provider },
                _originalProvider: { ...r.extracted_provider },
                _providerGroupId: r.related_provider_idx ?? i,
                materials: r.materials.map(m => {
                    const price    = Number(m.price) || 0;
                    const quantity = Number(m.quantity) || 0;
                    const discount = Number(m.discount) || 0;
                    const totalPrice = typeof m.total_price === 'number' && Number.isFinite(m.total_price)
                        ? m.total_price
                        : computeTotal(price, quantity, discount);

                    const originalMatch = m.original_match !== undefined ? m.original_match : !!m.has_match;
                    const action = m.action !== undefined ? m.action : (m.has_match ? 'link' : 'create');
                    const selectedMatch = m.selected_match !== undefined ? m.selected_match : (m.catalog_matches?.[0]?.id || null);
                    const selectedMatchName = m.selected_match_name !== undefined ? m.selected_match_name : (m.catalog_matches?.[0]?.name || null);

                    return {
                        ...m,
                        unit: normalizeUnit(m.unit),
                        original_match: originalMatch,
                        action,
                        selected_match: selectedMatch,
                        selected_match_name: selectedMatchName,
                        proposed_name: m.proposed_name || m.name || '',
                        provider_description: m.provider_description || m.description || '',
                        material_description: m.material_description || '',
                        keywords: Array.isArray(m.keywords) ? [...m.keywords] : (m.keyword ? [m.keyword] : []),
                        total_price: totalPrice,
                        total_mismatch: !!m.total_mismatch,
                    };
                }),
            }));

            items.forEach((item, i) => {
                const masterIdx = item._providerGroupId;
                if (masterIdx !== i && items[masterIdx]) {
                    item.extracted_provider = items[masterIdx].extracted_provider;
                }
            });

            return items;
        })()
    );

    const deleteTarget = ref(null);
    const showDeleteModal = ref(false);

    const resultDeleteTarget = ref<number | null>(null);
    const showResultDeleteModal = ref(false);

    const registeredMaterials = (result) => result.materials.filter(m => m.original_match);
    const newMaterials = (result) => result.materials.filter(m => !m.original_match);

    const toggleExpanded = (idx) => {
        editableResults.value[idx].expanded = !editableResults.value[idx].expanded;
    };

    const globalIdx = (rIdx, mat) => editableResults.value[rIdx].materials.indexOf(mat);

    const addProviderMaterial = (rIdx) => {
        const materials = editableResults.value[rIdx].materials;
        const maxIndex = materials.length > 0 ? Math.max(...materials.map(m => m.index ?? 0)) : 0;

        materials.push({
            index: maxIndex + 1,
            reference: '',
            name: '',
            model: '',
            provider_description: '',
            material_description: '',
            color: '',
            dimensions: '',
            keyword: '',
            keywords: [],
            proposed_name: '',
            price: 0,
            unit: 'ud',
            quantity: 1,
            discount: 0,
            total_price: 0,
            total_mismatch: false,
            catalog_matches: [],
            has_match: false,
            original_match: false,
            action: 'create',
            selected_match: null,
            selected_match_name: null,
            manual: true,
        });
    };

    const confirmRemoveMaterial = (rIdx, mIdx) => {
        deleteTarget.value = { rIdx, mIdx };
        showDeleteModal.value = true;
    };

    const executeRemoveMaterial = () => {
        if (deleteTarget.value) {
            const { rIdx, mIdx } = deleteTarget.value;
            editableResults.value[rIdx].materials.splice(mIdx, 1);
        }
        showDeleteModal.value = false;
        deleteTarget.value = null;
    };

    const confirmRemoveResult = (rIdx: number) => {
        resultDeleteTarget.value = rIdx;
        showResultDeleteModal.value = true;
    };

    const executeRemoveResult = (): number | null => {
        let fileIndex: number | null = null;
        if (resultDeleteTarget.value !== null) {
            fileIndex = editableResults.value[resultDeleteTarget.value]?._file_index ?? null;
            editableResults.value.splice(resultDeleteTarget.value, 1);
        }
        showResultDeleteModal.value = false;
        resultDeleteTarget.value = null;
        return fileIndex;
    };

    const totalMaterials = computed(() =>
        editableResults.value.reduce((sum, r) => sum + r.materials.length, 0)
    );

    const totalMatched = computed(() =>
        editableResults.value.reduce((sum, r) => sum + registeredMaterials(r).length, 0)
    );

    const totalNew = computed(() =>
        editableResults.value.reduce((sum, r) => sum + newMaterials(r).length, 0)
    );

    const fileExtension = (name) => {
        if (!name) return '';
        return name.split('.').pop()?.toLowerCase() || '';
    };

    const previewUrl = (result) => {
        const fileIndex = result._file_index;
        if (fileIndex === null || fileIndex === undefined || !result._file_path) return null;
        return route('import.preview-file', [props.sessionId, fileIndex]);
    };

    const openPreview = (e, result) => {
        e?.stopPropagation?.();
        const url = previewUrl(result);
        if (url) window.open(url, '_blank');
    };

    return {
        editableResults,
        deleteTarget,
        showDeleteModal,
        resultDeleteTarget,
        showResultDeleteModal,
        registeredMaterials,
        newMaterials,
        toggleExpanded,
        globalIdx,
        addProviderMaterial,
        confirmRemoveMaterial,
        executeRemoveMaterial,
        confirmRemoveResult,
        executeRemoveResult,
        totalMaterials,
        totalMatched,
        totalNew,
        fileExtension,
        previewUrl,
        openPreview,
    };
}
