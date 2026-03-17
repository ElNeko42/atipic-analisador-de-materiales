<script setup>
import { ref, onMounted, computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Plus, Pin, MoreVertical, Bookmark, Pencil, Trash2, Search } from 'lucide-vue-next';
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

const emit = defineEmits(['new-chat', 'pin', 'edit', 'delete']);

const activeMenu = ref(null);
const searchQuery = ref('');

const filteredSessions = computed(() => {
    if (!searchQuery.value.trim()) {
        return props.sessions;
    }
    
    const query = searchQuery.value.toLowerCase().trim();
    return props.sessions.filter(session => {
        const title = (session.title || '').toLowerCase();
        const sessionId = (session.session_id || '').toLowerCase();
        return title.includes(query) || sessionId.includes(query);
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

const pinSession = (session) => {
    activeMenu.value = null;
    emit('pin', session);
};

const editSession = (session) => {
    activeMenu.value = null;
    emit('edit', session);
};

const deleteSession = (session) => {
    activeMenu.value = null;
    emit('delete', session);
};
</script>

<template>
    <div 
        class="w-80 flex flex-col overflow-hidden h-full flex-shrink-0 text-gray-200 p-4"
        style="background: rgba(16, 17, 34, 0.6); -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px); border-right: 1px solid rgba(100, 116, 139, 0.1);"
    >
        <!-- New Conversation Button -->
        <button 
            @click="emit('new-chat')"
            class="flex w-full items-center justify-center gap-2 px-4 py-3 rounded-xl text-sm font-bold text-white shadow-lg shadow-[#64748b]/20 bg-[#64748b] hover:opacity-90 transition-all active:scale-[0.98] mb-6 cursor-pointer"
        >
            <Plus class="h-5 w-5" />
            {{ $t('New Conversation') }}
        </button>

        <!-- Filter Sessions Input -->
        <div class="relative mb-6">
            <Search class="absolute h-4 w-4 left-3 top-1/2 -translate-y-1/2 text-gray-400 z-10" />
            <TextInput 
                v-model="searchQuery"
                type="text"
                class="w-full bg-white/5 border-white/10 rounded-xl py-2 pl-10 pr-4 text-xs text-gray-300 focus:ring-[#64748b]/50 focus:border-[#64748b]/50 transition-all placeholder:text-gray-500"
                :placeholder="$t('Search conversations...')"
            />
        </div>

        <!-- Sessions List -->
        <p class="text-center text-[10px] font-bold uppercase tracking-widest text-slate-500 mb-2">
            {{ $t('Conversations') }}
        </p>
        <div class="flex-1 overflow-y-auto space-y-1">
            <template v-for="(session, index) in filteredSessions" :key="session.id">
                <!-- Divider between pinned and unpinned -->
                <div 
                    v-if="index > 0 && filteredSessions[index-1].is_pinned && !session.is_pinned"
                    class="my-2 border-b border-gray-700/30"
                ></div>

                <div class="group relative flex items-center">
                    <Link 
                        :href="route('chat.show', session.session_id)"
                        class="flex-1 px-3 py-3 rounded-xl transition-all pr-10 border mb-1"
                        :class="session.session_id === currentSessionId 
                            ? 'bg-indigo-600/10 text-indigo-400 border-indigo-500/20 shadow-sm shadow-indigo-500/10' 
                            : 'hover:bg-white/5 text-gray-400 border-transparent'"
                    >
                        <div class="flex items-center gap-2">
                            <div class="text-sm font-medium truncate flex-1">
                                {{ session.title || session.session_id }}
                            </div>
                        </div>
                    </Link>

                    <!-- Pinned Indicator / Actions Menu Button -->
                    <div class="absolute right-2 flex items-center justify-center h-full pointer-events-none">
                        <div class="relative flex items-center justify-center pointer-events-auto">
                            <!-- Show pin if pinned AND not hovering (group-hover:hidden) -->
                            <Pin 
                                v-if="session.is_pinned" 
                                class="h-3 w-3 transition-opacity"
                                :class="activeMenu === session.id ? 'opacity-0' : 'group-hover:opacity-0'"
                            />
                            
                            <!-- Show dots if hovering OR menu is active -->
                            <button 
                                @click="(e) => toggleMenu(e, session.id)"
                                class="py-1 px-0.25 rounded-md text-gray-400 hover:text-white hover:bg-white/10 transition-all z-10"
                                :class="[
                                    activeMenu === session.id ? 'opacity-100 bg-white/10' : 'opacity-0 group-hover:opacity-100',
                                    session.is_pinned ? 'absolute' : 'relative'
                                ]"
                            >
                                <MoreVertical class="h-5 w-5" />
                            </button>
                        </div>
                    </div>

                    <!-- Dropdown Menu -->
                    <div 
                        v-if="activeMenu === session.id"
                        class="absolute right-2 top-10 w-40 bg-gray-800 rounded-md shadow-lg border border-gray-700 py-1 z-20 text-gray-200"
                        @click.stop
                    >
                        <button 
                            @click="pinSession(session)"
                            class="w-full text-left px-4 py-2 text-sm hover:bg-white/5 flex items-center gap-2"
                        >
                            <Bookmark class="h-4 w-4" />
                            {{ session.is_pinned ? $t('Unpin') : $t('Pin') }}
                        </button>
                        <button 
                            @click="editSession(session)"
                            class="w-full text-left px-4 py-2 text-sm hover:bg-white/5 flex items-center gap-2"
                        >
                            <Pencil class="h-4 w-4" />
                            {{ $t('Edit') }}
                        </button>
                        <button 
                            @click="deleteSession(session)"
                            class="w-full text-left px-4 py-2 text-sm text-red-400 hover:bg-red-900/40 flex items-center gap-2"
                        >
                            <Trash2 class="h-4 w-4" />
                            {{ $t('Delete') }}
                        </button>
                    </div>
                </div>
            </template>
            
            <div v-if="sessions.length === 0" class="text-center p-4 text-gray-500 text-sm">
                {{ $t('No conversations yet.') }}
            </div>
        </div>
    </div>
</template>
