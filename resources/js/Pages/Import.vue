<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { useForm } from '@/Composables/useForm';
import { ref } from 'vue';

const fileInput = ref(null);
const files = ref([]);

const form = useForm({
    files: [],
    message: '',
});

const handleFileChange = (e) => {
    files.value = Array.from(e.target.files);
    form.files = files.value;
};

const submit = () => {
    if (form.files.length > 0 || form.message) {
        form.post(route('import.send'), {
            forceFormData: true,
            onSuccess: () => {
                form.message = '';
                files.value = [];
            },
        });
    }
};

const triggerFileInput = () => {
    fileInput.value.click();
};
</script>

<template>
    <Head :title="__('Import Data')" />

    <AuthenticatedLayout>
        <template #header>
            <h2
                class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200"
            >
                {{ __('Import Data') }}
            </h2>
        </template>

        <div class="space-y-6">
            <div class="w-full">
                <div
                    class="overflow-hidden bg-white dark:bg-gray-800 shadow-sm rounded-lg border border-gray-200 dark:border-gray-700"
                >
                    <div class="px-6 py-4 text-gray-900 dark:text-gray-100 italic text-sm bg-indigo-50 dark:bg-indigo-900/20 border-b border-indigo-200 dark:border-indigo-800">
                        {{ __('Upload a file (Excel, CSV, PDF) to import suppliers and materials.') }}
                    </div>

                    <div class="p-6 text-gray-900 dark:text-gray-100 flex flex-col h-[calc(100vh-16rem)]">
                        <!-- Chat history or results area -->
                        <div class="flex-1 overflow-y-auto p-4 bg-gray-50 dark:bg-gray-900 rounded-md mb-4 border border-gray-200 dark:border-gray-700">
                            <div v-if="files.length === 0" class="text-center text-gray-500 dark:text-gray-400 mt-20">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-12 w-12 mx-auto mb-4 opacity-50" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                                </svg>
                                {{ __('Start by uploading documents to process suppliers and materials.') }}
                            </div>
                            <div v-else class="flex flex-col gap-4">
                                <div class="bg-indigo-100 dark:bg-indigo-900 self-start p-3 rounded-lg text-sm max-w-[80%]">
                                    <p class="font-bold mb-1">{{ __('Files selected:') }}</p>
                                    <ul class="list-disc list-inside">
                                        <li v-for="f in files" :key="f.name">{{ f.name }}</li>
                                    </ul>
                                    <p class="mt-2 text-xs italic opacity-80">{{ __('Ask me anything about these files to refine the import.') }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- Input area -->
                        <div class="space-y-4">
                            <!-- File selector -->
                            <div class="flex items-center gap-4">
                                <input 
                                    type="file" 
                                    ref="fileInput" 
                                    class="hidden" 
                                    accept=".csv, .xlsx, .xls, .pdf"
                                    multiple
                                    @change="handleFileChange"
                                >
                                <button 
                                    type="button"
                                    @click="triggerFileInput"
                                    class="inline-flex items-center px-4 py-2 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-200 rounded-md hover:bg-gray-300 dark:hover:bg-gray-600 transition-colors text-sm font-medium cursor-pointer"
                                >
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                                    </svg>
                                    {{ files.length > 0 ? __('Add more files') : __('Attach documents') }}
                                </button>
                                <span v-if="files.length > 0" class="text-xs text-gray-500 truncate max-w-xs">
                                    {{ files.length }} {{ __('files selected') }}
                                </span>
                            </div>

                            <!-- Text area -->
                            <div class="flex gap-2">
                                <input 
                                    v-model="form.message"
                                    type="text" 
                                    class="flex-1 rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" 
                                    :placeholder="__('Ask something about the data...')"
                                    @keyup.enter="submit"
                                >
                                <button 
                                    @click="submit"
                                    :disabled="form.processing || (!form.file && !form.message)"
                                    class="px-6 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed font-medium"
                                >
                                    {{ __('Upload') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
