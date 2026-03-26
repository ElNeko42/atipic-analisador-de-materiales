<script setup>
import { ref, onMounted, computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Plus, MoreVertical, Trash2, Search, FileText } from 'lucide-vue-next';
import TextInput from '@/Components/Forms/TextInput.vue';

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
const searchQuery = ref('');

const filteredSessions = computed(() => {
    if (!searchQuery.value.trim()) {
        return props.sessions;
    }

    const query = searchQuery.value.toLowerCase().trim();
    return props.sessions.filter(session => {
        const sessionId = (session.session_id || '').toLowerCase();
        return sessionId.includes(query);
    });
});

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

const fileCount = (session) => {
    if (session.metadata?.total_files) return session.metadata.total_files;
    if (session.metadata?.import_files) return session.metadata.import_files.length;
    return 0;
};

const formatDate = (dateStr) => {
    if (!dateStr) return '';
    const d = new Date(dateStr);
    const now = new Date();
    const isToday = d.toDateString() === now.toDateString();
    const yesterday = new Date(now);
    yesterday.setDate(yesterday.getDate() - 1);
    const isYesterday = d.toDateString() === yesterday.toDateString();

    const time = d.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' });

    if (isToday) return `Hoy ${time}`;
    if (isYesterday) return `Ayer ${time}`;
    return d.toLocaleDateString('es-ES', { day: '2-digit', month: 'short' }) + ` ${time}`;
};

const sessionLabel = (session) => {
    const count = fileCount(session);
    const date = formatDate(session.created_at);
    if (count > 0) {
        return `${count} ${count === 1 ? 'documento' : 'documentos'}`;
    }
    return date || session.session_id;
};
</script>

<template>
    <div
        class="w-full md:w-80 flex flex-col overflow-hidden h-auto max-h-[35vh] md:max-h-none md:h-full flex-shrink-0 p-4 transition-colors duration-300 border-b md:border-b-0 md:border-r border-gray-200 dark:border-slate-100/10 bg-gray-50 dark:bg-slate-900/60 dark:backdrop-blur-xl"
    >
        <button
            @click="emit('new-import')"
            class="flex w-full items-center justify-center gap-2 px-4 py-3 rounded-xl text-sm font-bold text-white shadow-lg shadow-[#00aeef]/20 bg-[#00aeef] hover:opacity-90 transition-all active:scale-[0.98] mb-4 md:mb-6 cursor-pointer"
        >
            <Plus class="h-5 w-5" />
            {{ $t('New Import') }}
        </button>

        <div class="relative mb-4 md:mb-6">
            <Search class="absolute h-4 w-4 left-3 top-1/2 -translate-y-1/2 text-gray-400 dark:text-gray-500 z-10" />
            <TextInput
                v-model="searchQuery"
                type="text"
                class="w-full bg-white dark:bg-white/5 border-gray-200 dark:border-white/10 rounded-xl py-2 pl-10 pr-4 text-xs text-gray-700 dark:text-gray-300 focus:ring-[#00aeef]/50 focus:border-[#00aeef]/50 transition-all placeholder:text-gray-400 dark:placeholder:text-gray-500 shadow-sm dark:shadow-none"
                :placeholder="$t('Search imports...')"
            />
        </div>

        <p class="text-[10px] font-bold uppercase tracking-widest text-[#00aeef] dark:text-slate-500 mb-2 px-2 hidden md:block">
            {{ $t('Imports') }}
        </p>
        <div class="flex-1 overflow-y-auto space-y-1 custom-scrollbar">
            <template v-for="session in filteredSessions" :key="session.id">
                <div class="group relative flex items-center">
                    <Link
                        :href="route('import.show', session.session_id)"
                        class="flex-1 px-3 py-3 rounded-xl transition-all pr-10 border mb-1"
                        :class="session.session_id === currentSessionId
                            ? 'bg-[#00aeef]/10 text-[#00aeef] border-[#00aeef]/20 shadow-sm shadow-[#00aeef]/5'
                            : 'hover:bg-white dark:hover:bg-white/5 text-gray-600 dark:text-gray-400 border-transparent hover:border-gray-200 dark:hover:border-transparent hover:shadow-sm dark:hover:shadow-none'"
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
                                class="py-1 px-0.25 rounded-md text-gray-400 dark:text-gray-500 hover:text-gray-900 dark:hover:text-white hover:bg-gray-200 dark:hover:bg-white/10 transition-all z-10"
                                :class="activeMenu === session.id ? 'opacity-100 bg-gray-200 dark:bg-white/10' : 'opacity-0 md:group-hover:opacity-100'"
                            >
                                <MoreVertical class="h-5 w-5" />
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="activeMenu === session.id"
                        class="absolute right-2 top-10 w-40 bg-white dark:bg-gray-800 rounded-lg shadow-xl border border-gray-200 dark:border-gray-700 py-1 z-20 text-gray-700 dark:text-gray-200"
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

            <div v-if="sessions.length === 0" class="text-center p-4 text-gray-500 text-sm italic">
                {{ $t('No imports yet.') }}
            </div>
        </div>
    </div>
</template>
