<script setup>
import { ref, onMounted } from 'vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import { Link } from '@inertiajs/vue3';
import { MessageSquareText, ArrowDownUp, Users, Package, User, LogOut, Settings, ChevronDown, Menu, X, Moon, Sun } from 'lucide-vue-next';

const showingNavigationDropdown = ref(false);
const isDark = ref(false);

const toggleDarkMode = (e) => {
    e.preventDefault();
    e.stopPropagation();
    isDark.value = !isDark.value;    
    if (isDark.value) {
        document.documentElement.classList.add('dark');
        localStorage.setItem('theme', 'dark');
    } else {
        document.documentElement.classList.remove('dark');
        localStorage.setItem('theme', 'light');
    }
};

onMounted(() => {
    const savedTheme = localStorage.getItem('theme');
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;    
    isDark.value = savedTheme === 'dark' || (!savedTheme && prefersDark);    
    if (isDark.value) {
        document.documentElement.classList.add('dark');
    } else {
        document.documentElement.classList.remove('dark');
    }
});
</script>

<template>
    <nav class="border-b border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 sticky top-0 z-50 shadow-sm transition-colors duration-300">
        <!-- Primary Navigation Menu -->
        <div class="px-4 sm:px-6 lg:px-8 w-full">
            <div class="flex h-16 justify-between items-center">

                <!-- Logo + Page Title (Left) -->
                <div class="flex items-center w-1/4 gap-4">
                    <Link :href="route('chat')" class="flex items-center gap-2 hover:opacity-80 transition-opacity">
                        <ApplicationLogo
                            class="block h-8 w-auto fill-current text-[#00aeef]"
                        />
                        <span class="hidden lg:block text-lg font-bold tracking-tight text-gray-900 dark:text-white">Brain</span>
                    </Link>
                </div>

                <!-- Navigation Links (Centered) -->
                <div class="hidden sm:flex sm:items-center sm:justify-center flex-1">
                    <div class="flex space-x-8 h-16">
                        <NavLink
                            :href="route('chat')"
                            :active="route().current('chat')"
                        >
                            <MessageSquareText class="w-4 h-4 mr-2" />
                            {{ $t('Chat') }}
                        </NavLink>
                        <NavLink
                            :href="route('import')"
                            :active="route().current('import')"
                        >
                            <ArrowDownUp class="w-4 h-4 mr-2" />
                            {{ $t('Import') }}
                        </NavLink>
                        <NavLink
                            :href="route('providers.index')"
                            :active="route().current('providers.*')"
                        >
                            <Users class="w-4 h-4 mr-2" />
                            {{ $t('providers.title') }}
                        </NavLink>
                        <NavLink
                            :href="route('materials.index')"
                            :active="route().current('materials.*')"
                        >
                            <Package class="w-4 h-4 mr-2" />
                            {{ $t('materials.title') }}
                        </NavLink>
                    </div>
                </div>

                <!-- Settings Dropdown (Right) -->
                <div class="hidden sm:flex sm:items-center sm:justify-end w-1/4">
                    <div class="relative ms-3">
                        <Dropdown align="right" width="48">
                            <template #trigger>
                                <span class="inline-flex rounded-md">
                                    <button
                                        type="button"
                                        class="inline-flex items-center rounded-md border border-gray-100 dark:border-transparent bg-gray-50 dark:bg-gray-800 px-3 py-2 text-sm font-medium leading-4 text-gray-700 dark:text-gray-400 transition duration-150 ease-in-out hover:text-gray-900 dark:hover:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 focus:outline-none cursor-pointer"
                                    >
                                        <div class="flex items-center gap-2">
                                            <div class="h-6 w-6 rounded-full bg-[#00aeef]/10 dark:bg-[#00aeef]/20 flex items-center justify-center text-[#00aeef]">
                                                <User class="h-3.5 w-3.5" />
                                            </div>
                                            <span class="max-w-[100px] truncate uppercase text-[10px] tracking-wider font-bold">{{ $page.props.auth.user.name }}</span>
                                        </div>

                                        <ChevronDown class="-me-0.5 ms-2 h-4 w-4 text-gray-400" />
                                    </button>
                                </span>
                            </template>

                            <template #content>
                                <DropdownLink href="#" as="button" @click.stop="toggleDarkMode">
                                    <div class="flex items-center">
                                        <Sun v-if="isDark" class="mr-2 h-4 w-4" />
                                        <Moon v-else class="mr-2 h-4 w-4" />
                                        {{ isDark ? $t('Light Mode') : $t('Dark Mode') }}
                                    </div>
                                </DropdownLink>
                                <DropdownLink :href="route('profile.edit')">
                                    <Settings class="w-4 h-4 mr-2 inline" />
                                    {{ $t('Profile') }}
                                </DropdownLink>
                                <DropdownLink
                                    :href="route('logout')"
                                    method="post"
                                    as="button"
                                >
                                    <LogOut class="w-4 h-4 mr-2 inline" />
                                    {{ $t('Log Out') }}
                                </DropdownLink>
                            </template>
                        </Dropdown>
                    </div>
                </div>

                <!-- Hamburger -->
                <div class="-me-2 flex items-center sm:hidden">
                    <button
                        @click="showingNavigationDropdown = !showingNavigationDropdown"
                        class="inline-flex items-center justify-center rounded-md p-2 text-gray-400 dark:text-gray-500 transition duration-150 ease-in-out hover:bg-gray-100 dark:hover:bg-gray-900 hover:text-gray-500 dark:hover:text-gray-400 focus:bg-gray-100 dark:focus:bg-gray-900 focus:text-gray-500 dark:focus:text-gray-400 focus:outline-none"
                    >
                        <Menu v-if="!showingNavigationDropdown" class="h-6 w-6" />
                        <X v-else class="h-6 w-6" />
                    </button>
                </div>
            </div>
        </div>

        <!-- Responsive Navigation Menu -->
        <div
            :class="{
                block: showingNavigationDropdown,
                hidden: !showingNavigationDropdown,
            }"
            class="sm:hidden"
        >
            <div class="space-y-1 pb-3 pt-2">
                <ResponsiveNavLink
                    :href="route('chat')"
                    :active="route().current('chat')"
                >
                    <div class="flex items-center">
                        <MessageSquareText class="w-4 h-4 mr-2" />
                        {{ $t('Chat') }}
                    </div>
                </ResponsiveNavLink>
                <ResponsiveNavLink
                    :href="route('import')"
                    :active="route().current('import')"
                >
                    <div class="flex items-center">
                        <ArrowDownUp class="w-4 h-4 mr-2" />
                        {{ $t('Import') }}
                    </div>
                </ResponsiveNavLink>
                <ResponsiveNavLink
                    :href="route('providers.index')"
                    :active="route().current('providers.*')"
                >
                    <div class="flex items-center">
                        <Users class="w-4 h-4 mr-2" />
                        {{ $t('providers.title') }}
                    </div>
                </ResponsiveNavLink>
                <ResponsiveNavLink
                    :href="route('materials.index')"
                    :active="route().current('materials.*')"
                >
                    <div class="flex items-center">
                        <Package class="w-4 h-4 mr-2" />
                        {{ $t('materials.title') }}
                    </div>
                </ResponsiveNavLink>
            </div>

            <!-- Responsive Settings Options -->
            <div class="border-t border-gray-200 dark:border-gray-600 pb-1 pt-4">
                <div class="px-4">
                    <div class="text-base font-medium text-gray-800 dark:text-gray-200">
                        {{ $page.props.auth.user.name }}
                    </div>
                    <div class="text-sm font-medium text-gray-500">
                        {{ $page.props.auth.user.email }}
                    </div>
                </div>

                <div class="mt-3 space-y-1">
                    <ResponsiveNavLink
                        href="#"
                        as="button"
                        @click.stop="toggleDarkMode"
                    >
                        <div class="flex items-center">
                            <Sun v-if="isDark" class="mr-2 h-4 w-4" />
                            <Moon v-else class="mr-2 h-4 w-4" />
                            {{ isDark ? $t('Light Mode') : $t('Dark Mode') }}
                        </div>
                    </ResponsiveNavLink>
                    <ResponsiveNavLink :href="route('profile.edit')">
                        {{ $t('Profile') }}
                    </ResponsiveNavLink>
                    <ResponsiveNavLink
                        :href="route('logout')"
                        method="post"
                        as="button"
                    >
                        {{ $t('Log Out') }}
                    </ResponsiveNavLink>
                </div>
            </div>
        </div>
    </nav>
</template>
