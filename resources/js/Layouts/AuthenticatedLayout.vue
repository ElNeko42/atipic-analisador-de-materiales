<script setup>
import TopBar from '@/Components/TopBar.vue';
import ToastList from '@/Components/ToastList.vue';
</script>

<template>
    <div class="min-h-screen bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100">

        <!-- Top Navigation Menu con slot header -->
        <TopBar>
            <template #header>
                <slot name="header" />
            </template>
        </TopBar>

        <!-- Main Content Area -->
        <div class="flex flex-col min-w-0">

            <!-- Main Page Content -->
            <main class="flex-1">
                <slot />
            </main>
        </div>

        <ToastList />
    </div>
</template>


