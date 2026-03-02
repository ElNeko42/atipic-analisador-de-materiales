import { onBeforeUnmount, onMounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

/**
 * Composable reutilizable para prevenir la pérdida accidental de datos en formularios Inertia.
 *
 * @param {Object} form - El objeto formulario reactivo de Inertia.
 * @returns {Object} - { showModal, confirmLeave, cancelLeave } para conectar al Modal.
 */
export function useUnsavedChanges(form) {
    const page = usePage();
    const t = (key) => page.props.translations?.[key] || key;
    const showModal = ref(false);
    let pendingVisit = null;
    let isConfirmed = false;

    // 1. Protección nativa del navegador (F5 / Cerrar Pestaña)
    const onBeforeUnload = (e) => {
        if (form.isDirty) {
            e.preventDefault();
            e.returnValue = t('You have unsaved changes. Are you sure you want to leave?');
            return e.returnValue;
        }
    };

    // 2. Protección de navegación Interna (Inertia)
    let removeInertiaListener = null;

    const confirmLeave = () => {
        if (pendingVisit) {
            isConfirmed = true;
            showModal.value = false;

            router.visit(pendingVisit.url, {
                method: pendingVisit.method,
                data: pendingVisit.data,
                replace: pendingVisit.replace,
                preserveScroll: pendingVisit.preserveScroll,
                preserveState: pendingVisit.preserveState,
            });
        }
    };

    const cancelLeave = () => {
        showModal.value = false;
        pendingVisit = null;
    };

    onMounted(() => {
        window.addEventListener('beforeunload', onBeforeUnload);

        removeInertiaListener = router.on('before', (event) => {
            if (isConfirmed) {
                isConfirmed = false;
                return;
            }

            const method = event.detail.visit.method.toLowerCase();
            const isSubmitting = form.processing || ['post', 'put', 'patch', 'delete'].includes(method);

            if (form.isDirty && !isSubmitting) {
                event.preventDefault();
                pendingVisit = event.detail.visit;
                showModal.value = true;
            }
        });
    });

    onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', onBeforeUnload);
        if (removeInertiaListener) {
            removeInertiaListener();
        }
    });

    return {
        showModal,
        confirmLeave,
        cancelLeave
    };
}
