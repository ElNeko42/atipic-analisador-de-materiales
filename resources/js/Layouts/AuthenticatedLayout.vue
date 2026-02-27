<script setup>
import TopBar from '@/Components/TopBar.vue';
import ToastList from '@/Components/ToastList.vue';
</script>

<template>
    <div class="min-h-screen bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100">
        <!-- Top Navigation Menu -->
        <TopBar />

        <!-- Main Content Area -->
        <div class="flex flex-col min-w-0">
            <!-- Page Heading -->
            <header 
                v-if="$slots.header" 
                class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 shadow-sm"
            >
                <div class="px-8 py-4">
                    <slot name="header" />
                </div>
            </header>

            <!-- Main Page Content -->
            <main class="flex-1 p-8">
                <slot />
            </main>
        </div>

        <ToastList />
    </div>
</template>


