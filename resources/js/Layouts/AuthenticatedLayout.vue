<script setup>
import TopBar from '@/Components/TopBar.vue';
import ToastList from '@/Components/ToastList.vue';
</script>

<template>
    <div class="min-h-screen bg-[#f8fafc] dark:bg-[#0f172a] text-gray-900 dark:text-gray-100">

        <!-- Top Navigation Menu con slot header -->
        <TopBar>
            <template #header>
                <slot name="header" />
            </template>
        </TopBar>

        <!-- Main Content Area -->
        <div class="relative flex flex-col min-w-0 overflow-hidden">

            <!-- Main Page Content -->
            <main class="flex-1">
                <slot />
            </main>

            <div class="absolute -top-24 -right-24 h-96 w-96 rounded-full bg-[#64748b]/10 blur-[100px] pointer-events-none"></div>
            <div class="absolute -bottom-24 -left-24  h-96 w-96 rounded-full bg-[#64748b]/5 blur-[100px] pointer-events-none"></div>
        </div>

        <ToastList />
    </div>
</template>


