<script setup>
import { ref, onMounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Plus, MoreVertical, Trash2, FileText, ChevronLeft } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';

const props = defineProps({
    sessions: {
        type: Array,
        required: true,
    },
    currentSessionId: {
        type: String,
        default: null,
    },
});

const emit = defineEmits(['new-import', 'delete']);

const activeMenu = ref(null);
const isCollapsed = ref(false);

const toggleMenu = (e, id) => {
    e.preventDefault();
    e.stopPropagation();
    activeMenu.value = activeMenu.value === id ? null : id;
};

onMounted(() => {
    window.addEventListener('click', () => activeMenu.value = null);
});

const deleteSession = (session) => {
    activeMenu.value = null;
    emit('delete', session);
};

// @TODO HAY QUE MODIFICAR ESTO, PORQUE LO TIENE QUE COGER DE LA BBDD NO DEL METADATA, ESTO YA TE LO DA LA TABLA IMPORT_SESSION_FILES
const fileCount = (session) => {
    if (session.metadata?.total_files) return session.metadata.total_files;
    if (session.metadata?.import_files) return session.metadata.import_files.length;
    return 0;
};

const formatDate = (dateStr) => {
    if (!dateStr) return '';
    const d = new Date(dateStr);
    const now = new Date();
    const yesterday = new Date(now);
    yesterday.setDate(yesterday.getDate() - 1);

    const time = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

    if (d.toDateString() === now.toDateString())       return `${trans('Today')} ${time}`;
    if (d.toDateString() === yesterday.toDateString()) return `${trans('Yesterday')} ${time}`;

    return d.toLocaleDateString([], { day: '2-digit', month: 'short' }) + ` ${time}`;
};

const sessionLabel = (session) => {
    const count = fileCount(session);
    if (count > 0) {
        return `${count} ${count === 1 ? trans('document') : trans('documents')}`;
    }
    return formatDate(session.created_at) || session.session_id;
};
</script>

<template>
    <div
        class="transition-all duration-300 ease-in-out relative flex-shrink-0 z-40 overflow-visible"
        :class="isCollapsed ? 'w-0 md:w-14' : 'w-full md:w-80'"
    >
        <button
            @click="isCollapsed = !isCollapsed"
            class="absolute top-6 z-50 hidden md:flex h-9 w-9 items-center justify-center rounded-full border-2 shadow-lg transition-all duration-300 cursor-pointer hover:scale-110"
            :class="isCollapsed
                ? 'right-2.5 border-[#00aeef] bg-white dark:bg-slate-800 text-[#00aeef] hover:bg-[#00aeef]/10 shadow-[#00aeef]/30'
                : '-right-5 border-[#00aeef]/60 bg-white dark:bg-slate-800 text-[#00aeef] hover:bg-[#00aeef]/10 shadow-[#00aeef]/20'"
            :title="isCollapsed ? $t('Expand sidebar') : $t('Collapse sidebar')"
        >
            <ChevronLeft class="h-4 w-4 transition-transform duration-300" :class="isCollapsed ? 'rotate-180' : ''" />
        </button>

        <div
            class="flex flex-col overflow-hidden h-auto max-h-[35vh] md:max-h-none md:h-full transition-all duration-300 border-b md:border-b-0 md:border-r border-slate-200 dark:border-slate-100/10 bg-slate-100 dark:bg-slate-900/60 dark:backdrop-blur-xl"
            :class="isCollapsed ? 'w-0 p-0 opacity-0' : 'w-full md:w-80 p-4 opacity-100'"
        >
            <div class="flex-1 flex flex-col h-full md:w-[18rem] min-w-[18rem]">
                <div class="flex items-center justify-between mb-4 md:mb-6 shrink-0">
                    <button
                        @click="emit('new-import')"
                        class="flex flex-1 items-center justify-center gap-2 px-4 py-3 rounded-xl text-sm font-bold text-white shadow-lg shadow-[#00aeef]/20 bg-[#00aeef] hover:opacity-90 transition-all active:scale-[0.98] cursor-pointer"
                    >
                        <Plus class="h-5 w-5 shrink-0" />
                        <span class="truncate">{{ $t('New Import') }}</span>
                    </button>
                    <button
                        @click="isCollapsed = !isCollapsed"
                        class="md:hidden ml-2 p-2 rounded-lg text-slate-400 dark:text-gray-500 hover:text-slate-900 dark:hover:text-white hover:bg-slate-200 dark:hover:bg-white/10 transition-all"
                    >
                        <ChevronLeft class="h-5 w-5 transition-transform duration-300" :class="isCollapsed ? 'rotate-180' : ''" />
                    </button>
                </div>

                <p class="text-[10px] font-bold uppercase tracking-widest text-[#00aeef] dark:text-slate-500 mb-2 px-2 hidden md:block shrink-0">
                    {{ $t('Imports') }}
                </p>

                <div class="flex-1 overflow-y-auto space-y-1 custom-scrollbar">
                    <template v-for="session in sessions" :key="session.id">
                        <div class="group relative flex items-center">
                            <Link
                                :href="route('import.show', session.session_id)"
                                class="flex-1 px-3 py-3 rounded-xl transition-all pr-10 border mb-1"
                                :class="session.session_id === currentSessionId
                                    ? 'bg-[#00aeef]/10 text-[#00aeef] border-[#00aeef]/20 shadow-sm shadow-[#00aeef]/5'
                                    : 'hover:bg-white dark:hover:bg-white/5 text-slate-600 dark:text-gray-400 border-transparent hover:border-slate-200 dark:hover:border-transparent hover:shadow-sm dark:hover:shadow-none'"
                            >
                                <div class="flex items-center gap-2.5">
                                    <FileText class="w-4 h-4 shrink-0 opacity-50" />
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium truncate">
                                            {{ sessionLabel(session) }}
                                        </p>
                                        <p class="text-[11px] opacity-60 mt-0.5">
                                            {{ formatDate(session.created_at) }}
                                        </p>
                                    </div>
                                </div>
                            </Link>

                            <div class="absolute right-2 flex items-center justify-center h-full pointer-events-none">
                                <div class="relative flex items-center justify-center pointer-events-auto">
                                    <button
                                        @click="(e) => toggleMenu(e, session.id)"
                                        class="py-1 px-0.25 rounded-md text-slate-400 dark:text-gray-500 hover:text-slate-900 dark:hover:text-white hover:bg-slate-200 dark:hover:bg-white/10 transition-all z-10"
                                        :class="activeMenu === session.id ? 'opacity-100 bg-slate-200 dark:bg-white/10' : 'opacity-0 md:group-hover:opacity-100'"
                                    >
                                        <MoreVertical class="h-5 w-5" />
                                    </button>
                                </div>
                            </div>

                            <div
                                v-if="activeMenu === session.id"
                                class="absolute right-2 top-10 w-40 bg-white dark:bg-gray-800 rounded-lg shadow-xl border border-slate-200 dark:border-gray-700 py-1 z-20 text-slate-700 dark:text-gray-200"
                                @click.stop
                            >
                                <button
                                    @click="deleteSession(session)"
                                    class="w-full text-left px-4 py-2 text-sm text-red-500 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/40 flex items-center gap-2"
                                >
                                    <Trash2 class="h-4 w-4" />
                                    {{ $t('Delete') }}
                                </button>
                            </div>
                        </div>
                    </template>

                    <div v-if="sessions.length === 0" class="text-center p-4 text-slate-500 text-sm italic">
                        {{ $t('No imports yet.') }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
