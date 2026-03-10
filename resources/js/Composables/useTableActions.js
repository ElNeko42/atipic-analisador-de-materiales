import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

export function useTableActions() {
    const deleteState = ref({
        show: false,
        routeName: '',
        id: '',
        title: '',
        message: '',
    });

    /**
     * Prepara el estado para mostrar el modal de confirmación.
     */
    const confirmDelete = (routeName, id, options = {}) => {
        deleteState.value = {
            show: true,
            routeName,
            id,
            title: options.title || 'Confirm Action',
            message: options.message || 'Are you sure you want to delete this record?',
        };
    };

    /**
     * Ejecuta el borrado real tras la confirmación en el modal.
     */
    const executeDelete = () => {
        if (!deleteState.value.routeName || !deleteState.value.id) return;

        router.delete(route(deleteState.value.routeName, deleteState.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                closeDeleteModal();
            },
        });
    };

    const closeDeleteModal = () => {
        deleteState.value.show = false;
    };

    return {
        deleteState,
        confirmDelete,
        executeDelete,
        closeDeleteModal,
    };
}
