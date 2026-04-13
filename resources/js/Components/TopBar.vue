<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import { Link } from '@inertiajs/vue3';
import {
    MessageSquareText, ArrowDownUp, Users, Package,
    User, LogOut, Settings, ChevronDown, Menu, X, Moon, Sun,
    Trash2, // TODO: TEMP — borrar cuando se elimine el botón Reset DB
} from 'lucide-vue-next';
import axios from 'axios'; // TODO: TEMP — borrar si no se usa en otro sitio de este componente

const page = usePage();
const showingNavigationDropdown = ref(false);
const isDark = ref(false);

// ============================================================
// TODO: TEMP — Bloque Reset DB — BORRAR ANTES DE PRODUCCIÓN
// ============================================================
const showResetModal = ref(false);
const isResetting = ref(false);

const resetAll = async () => {
    isResetting.value = true;
    try {
        await axios.delete(route('dev.reset-all'));
        showResetModal.value = false;
        router.visit(route('chat'));
    } catch (e) {
        alert('Error al resetear: ' + (e.response?.data?.message ?? e.message));
    } finally {
        isResetting.value = false;
    }
};
// ============================================================
// FIN bloque TEMP Reset DB
// ============================================================

const toggleDarkMode = (e) => {
    e.preventDefault();
    e.stopPropagation();
    isDark.value = !isDark.value;
    document.documentElement.classList.toggle('dark', isDark.value);
    localStorage.setItem('theme', isDark.value ? 'dark' : 'light');
};

const POLL_INTERVAL = 15_000; // 15 s — ajusta a tu gusto
let pollTimer = null;

const refreshCredits = () => {
    router.reload({ only: ['credits'] });
};

const startPolling = () => {
    pollTimer = setInterval(refreshCredits, POLL_INTERVAL);
};

const stopPolling = () => {
    clearInterval(pollTimer);
    pollTimer = null;
};

onMounted(() => {
    const savedTheme = localStorage.getItem('theme');
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    isDark.value = savedTheme === 'dark' || (!savedTheme && prefersDark);
    document.documentElement.classList.toggle('dark', isDark.value);

    startPolling();
});

onUnmounted(() => {
    stopPolling();
});
</script>

<template>
    <nav class="border-b border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 sticky top-0 z-50 shadow-sm transition-colors duration-300">
        <div class="px-4 sm:px-6 lg:px-8 w-full">
            <div class="flex h-16 justify-between items-center">

                <div class="flex items-center w-1/4 gap-4">
                    <Link :href="route('chat')" class="flex items-center gap-2 hover:opacity-80 transition-opacity">
                        <ApplicationLogo
                            class="block h-8 w-auto fill-current text-[#00aeef]"
                        />
                    </Link>
                    <span v-if="$slots.header">
                        <slot name="header" />
                    </span>
                </div>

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

                <div class="hidden sm:flex sm:items-center sm:justify-end w-1/4 gap-4">

                    <!-- TODO: TEMP — Botón Reset DB — BORRAR ANTES DE PRODUCCIÓN -->
                    <button
                        @click="showResetModal = true"
                        class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-red-200 dark:border-red-800/50 bg-red-50 dark:bg-red-950/30 text-red-600 dark:text-red-400 text-xs font-semibold hover:bg-red-100 dark:hover:bg-red-950/60 transition-colors cursor-pointer"
                        title="[TEMP] Resetear toda la base de datos"
                    >
                        <Trash2 class="w-3.5 h-3.5" />
                        Reset DB
                    </button>
                    <!-- FIN TEMP Reset DB -->

                    <div class="flex items-center gap-3 border-r border-gray-200 dark:border-gray-700 pr-4">
                        <div class="flex flex-col items-end leading-tight">
                            <span class="text-[9px] text-gray-500 dark:text-gray-400 uppercase tracking-tighter font-bold">
                                Créditos Consumidos
                            </span>
                            <span class="text-xs font-black text-[#00aeef]">
                                {{ $page.props.credits.used }} <span class="text-gray-400 font-medium">/ {{ $page.props.credits.total }}</span>
                            </span>
                        </div>
                        <div class="w-16 h-1.5 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden">
                            <div
                                class="h-full bg-[#00aeef] transition-all duration-700 ease-out"
                                :style="{ width: $page.props.credits.percentage + '%' }"
                            ></div>
                        </div>
                    </div>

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

        <div
            :class="{
                block: showingNavigationDropdown,
                hidden: !showingNavigationDropdown,
            }"
            class="sm:hidden"
        >
            <div class="px-4 py-2 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between bg-gray-50/50 dark:bg-gray-900/50">
                <span class="text-[10px] font-bold uppercase text-gray-500 tracking-wider">Créditos Consumidos</span>
                <span class="text-xs font-bold text-[#00aeef]">{{ $page.props.credits.used }} / {{ $page.props.credits.total }}</span>
            </div>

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

    <!-- TODO: TEMP — Modal Reset DB — BORRAR ANTES DE PRODUCCIÓN -->
    <Teleport to="body">
        <div v-if="showResetModal"
            class="fixed inset-0 z-[200] flex items-center justify-center bg-black/50 backdrop-blur-sm"
            @click.self="showResetModal = false">
            <div class="w-full max-w-sm mx-4 rounded-2xl bg-white dark:bg-gray-800 shadow-2xl overflow-hidden">
                <div class="px-6 py-5 border-b border-gray-100 dark:border-gray-700">
                    <div class="flex items-center gap-3">
                        <div class="flex h-10 w-10 items-center justify-center rounded-full bg-red-100 dark:bg-red-950/40">
                            <Trash2 class="w-5 h-5 text-red-600 dark:text-red-400" />
                        </div>
                        <div>
                            <p class="font-bold text-gray-900 dark:text-gray-100">¿Resetear toda la base de datos?</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                Se borrarán proveedores, materiales, imports, chats y tokens.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="px-6 py-4 flex gap-3 justify-end">
                    <button @click="showResetModal = false"
                        class="px-4 py-2 rounded-xl border border-gray-200 dark:border-gray-600 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors cursor-pointer">
                        Cancelar
                    </button>
                    <button @click="resetAll" :disabled="isResetting"
                        class="flex items-center gap-2 px-4 py-2 rounded-xl bg-red-600 text-white text-sm font-semibold hover:bg-red-700 transition-colors disabled:opacity-50 cursor-pointer">
                        <Trash2 v-if="!isResetting" class="w-4 h-4" />
                        <span v-else class="w-4 h-4 border-2 border-white/30 border-t-white rounded-full animate-spin" />
                        {{ isResetting ? 'Borrando...' : 'Sí, resetear todo' }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
    <!-- FIN TEMP Modal Reset DB -->
</template>
