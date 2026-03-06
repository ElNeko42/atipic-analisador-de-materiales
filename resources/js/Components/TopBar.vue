<script setup>
import { ref } from 'vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import { Link } from '@inertiajs/vue3';
import { MessageSquareText, ArrowDownUp, Users, Package, User, LogOut, Settings, ChevronDown, Menu, X } from 'lucide-vue-next';

const showingNavigationDropdown = ref(false);
</script>

<template>
    <nav class="border-b border-gray-100 dark:border-gray-700 bg-white dark:bg-gray-800 sticky top-0 z-50">
        <!-- Primary Navigation Menu -->
        <div class="px-4 sm:px-6 lg:px-8 w-full">
            <div class="flex h-16 justify-between items-center">

                <!-- Logo + Page Title (Left) -->
                <div class="flex items-center w-1/4 gap-4">
                    <Link :href="route('chat')">
                        <ApplicationLogo
                            class="block h-9 w-auto fill-current text-gray-800 dark:text-gray-200"
                        />
                    </Link>
                    <span v-if="$slots.header">
                        <slot name="header" />
                    </span>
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
                                        class="inline-flex items-center rounded-md border border-transparent bg-white dark:bg-gray-800 px-3 py-2 text-sm font-medium leading-4 text-gray-500 dark:text-gray-400 transition duration-150 ease-in-out hover:text-gray-700 dark:hover:text-gray-300 focus:outline-none cursor-pointer"
                                    >
                                        <User class="w-4 h-4 mr-2" />
                                        {{ $page.props.auth.user.name }}

                                        <ChevronDown class="-me-0.5 ms-2 h-4 w-4 text-gray-400" />
                                    </button>
                                </span>
                            </template>

                            <template #content>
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
