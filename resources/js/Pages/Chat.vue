<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Chat IA" />

    <AuthenticatedLayout>
        <template #header>
            <h2
                class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200"
            >
                {{ __('Chat IA') }}
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div
                    class="overflow-hidden bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg"
                >
                    <div class="p-6 text-gray-900 dark:text-gray-100">
                        <div class="flex flex-col h-[60vh]">
                            <div class="flex-1 overflow-y-auto p-4 bg-gray-50 dark:bg-gray-900 rounded-md mb-4 border border-gray-200 dark:border-gray-700">
                                <div class="text-center text-gray-500 dark:text-gray-400 mt-10">
                                    {{ __('Hello! I am your AI assistant. How can I help you today?') }}
                                </div>
                            </div>
                            <div class="flex gap-2">
                                <input 
                                    type="text" 
                                    class="flex-1 rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" 
                                    :placeholder="__('Type your message here...')"
                                >
                                <button class="px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 transition-colors">
                                    {{ __('Envíar') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
