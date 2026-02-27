<script setup>
import { ref, onMounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useTranslation } from '@/Composables/useTranslation';
import { Plus, Pin, MoreVertical, Bookmark, Pencil, Trash2 } from 'lucide-vue-next';

const { __ } = useTranslation();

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
    <div class="w-1/4 lg:w-1/5 bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg flex flex-col overflow-hidden">
        <!-- New Chat Button -->
        <div class="p-4 border-b border-gray-200 dark:border-gray-700">
            <button 
                @click="emit('new-chat')"
                class="w-full px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 transition-colors flex items-center justify-center gap-2 cursor-pointer"
            >
                <Plus class="h-5 w-5" />
                {{ __('New Chat') }}
            </button>
        </div>

        <!-- Sessions List -->
        <div class="flex-1 overflow-y-auto p-2 space-y-1">
            <template v-for="(session, index) in sessions" :key="session.id">
                <!-- Divider between pinned and unpinned -->
                <div 
                    v-if="index > 0 && sessions[index-1].is_pinned && !session.is_pinned"
                    class="my-2 border-b border-gray-200 dark:border-gray-700"
                ></div>

                <div class="group relative flex items-center">
                    <Link 
                        :href="route('chat.show', session.session_id)"
                        class="flex-1 p-3 rounded-md transition-colors pr-10"
                        :class="session.session_id === currentSessionId 
                            ? 'bg-indigo-50 dark:bg-indigo-900/20 border-l-4 border-indigo-500' 
                            : 'hover:bg-gray-100 dark:hover:bg-gray-700'"
                    >
                        <div class="flex items-center gap-2">
                            <div class="text-sm font-medium text-gray-900 dark:text-gray-100 truncate flex-1">
                                {{ session.title || session.session_id }}
                            </div>
                        </div>
                        <div class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                            {{ new Date(session.updated_at).toLocaleDateString() }}
                        </div>
                    </Link>

                    <!-- Pinned Indicator / Actions Menu Button -->
                    <div class="absolute right-2 flex items-center justify-center h-full pointer-events-none">
                        <div class="relative flex items-center justify-center pointer-events-auto">
                            <!-- Show pin if pinned AND not hovering (group-hover:hidden) -->
                            <Pin 
                                v-if="session.is_pinned" 
                                class="h-4 w-4 text-indigo-500 fill-current transition-opacity"
                                :class="activeMenu === session.id ? 'opacity-0' : 'group-hover:opacity-0'"
                            />
                            
                            <!-- Show dots if hovering OR menu is active -->
                            <button 
                                @click="(e) => toggleMenu(e, session.id)"
                                class="p-1 rounded-md text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-600 transition-all z-10"
                                :class="[
                                    activeMenu === session.id ? 'opacity-100 bg-gray-200 dark:bg-gray-600' : 'opacity-0 group-hover:opacity-100',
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
                        class="absolute right-2 top-10 w-40 bg-white dark:bg-gray-700 rounded-md shadow-lg border border-gray-200 dark:border-gray-600 py-1 z-20"
                        @click.stop
                    >
                        <button 
                            @click="pinSession(session)"
                            class="w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-600 flex items-center gap-2"
                        >
                            <Bookmark class="h-4 w-4" />
                            {{ session.is_pinned ? __('Unpin') : __('Pin') }}
                        </button>
                        <button 
                            @click="editSession(session)"
                            class="w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-600 flex items-center gap-2"
                        >
                            <Pencil class="h-4 w-4" />
                            {{ __('Edit') }}
                        </button>
                        <button 
                            @click="deleteSession(session)"
                            class="w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20 flex items-center gap-2"
                        >
                            <Trash2 class="h-4 w-4" />
                            {{ __('Delete') }}
                        </button>
                    </div>
                </div>
            </template>
            
            <div v-if="sessions.length === 0" class="text-center p-4 text-gray-500 text-sm">
                {{ __('No conversations yet.') }}
            </div>
        </div>
    </div>
</template>
