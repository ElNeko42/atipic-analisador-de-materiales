<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref, onMounted, nextTick } from 'vue';
import axios from 'axios';
import { trans } from 'laravel-vue-i18n';
import ChatSidebar from '@/Components/Chat/ChatSidebar.vue';
import ChatMessageList from '@/Components/Chat/ChatMessageList.vue';
import ChatInput from '@/Components/Chat/ChatInput.vue';
import EditSessionModal from '@/Components/Chat/EditSessionModal.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import { Download } from 'lucide-vue-next';

const props = defineProps({
    sessions: Array,
    currentSessionId: String,
    initialMessages: Array,
    agent: {
        type: Object,
        required: true,
    },
});

// ── State ────────────────────────────────────────────────────────────────────
const messages = ref(props.initialMessages || []);
const userInput = ref('');
const isProcessing = ref(false);
const chatContainer = ref(null);
const sessionId = ref(props.currentSessionId || null);

// ── Modal State ──────────────────────────────────────────────────────────────
const editingSession = ref(null);
const showEditModal = ref(false);

const sessionToDelete = ref(null);
const showDeleteModal = ref(false);

// ── Lifecycle ────────────────────────────────────────────────────────────────
onMounted(async () => {
    if (!sessionId.value) {
        sessionId.value = generateSessionId();
        messages.value.push({
            id: Date.now(),
            text: props.agent.welcome_message,
            isUser: false,
            timestamp: new Date(),
        });
    } else {
        await scrollToBottom();
    }
});

// ── Helpers ──────────────────────────────────────────────────────────────────
const generateSessionId = () => 'sess_' + Math.random().toString(36).substr(2, 9);

const scrollToBottom = async () => {
    await nextTick();
    if (chatContainer.value) {
        chatContainer.value.scrollTop = chatContainer.value.scrollHeight;
    }
};

// ── Chat Actions ─────────────────────────────────────────────────────────────
const sendMessage = async () => {
    const text = userInput.value.trim();
    if (!text || isProcessing.value) return;

    messages.value.push({
        id: Date.now(),
        text,
        isUser: true,
        timestamp: new Date(),
    });

    userInput.value = '';
    isProcessing.value = true;
    await scrollToBottom();

    try {
        const response = await axios.post(route('chat.send'), {
            message: text,
            sessionId: sessionId.value,
        });

        const data = response.data;
        let botText = '';

        if (data.output && typeof data.output === 'string') {
            botText = data.output;
        } else if (data.output?.output) {
            botText = data.output.output;
        } else {
            botText = JSON.stringify(data);
        }

        messages.value.push({
            id: Date.now() + 1,
            text: botText,
            isUser: false,
            timestamp: new Date(),
            metadata: data.metadata || {},
        });

        if (!props.currentSessionId) {
            router.visit(route('chat.show', sessionId.value), {
                preserveState: true,
                preserveScroll: true,
                only: ['sessions'],
            });
        }
    } catch (error) {
        console.error('Chat error:', error);
        messages.value.push({
            id: Date.now() + 1,
            text: trans('Sorry, I encountered an error communicating with the server.'),
            isUser: false,
            timestamp: new Date(),
            isError: true,
        });
    } finally {
        isProcessing.value = false;
        await scrollToBottom();
    }
};

const createNewConversation = () => router.visit(route('chat'));

// ── Sidebar Actions ──────────────────────────────────────────────────────────
const pinSession = (session) => {
    router.post(route('chat.pin', session.session_id), {}, {
        preserveScroll: true,
        only: ['sessions'],
    });
};

const openEditModal = (session) => {
    editingSession.value = session;
    showEditModal.value = true;
};

const updateTitle = (newTitle) => {
    if (!editingSession.value) return;

    router.patch(route('chat.update', editingSession.value.session_id), {
        title: newTitle,
    }, {
        onSuccess: () => {
            showEditModal.value = false;
            editingSession.value = null;
        },
        preserveScroll: true,
        only: ['sessions'],
    });
};

const confirmDeletion = (session) => {
    sessionToDelete.value = session;
    showDeleteModal.value = true;
};

const deleteSession = () => {
    if (!sessionToDelete.value) return;

    router.delete(route('chat.destroy', sessionToDelete.value.session_id), {
        onSuccess: () => {
            if (sessionId.value === sessionToDelete.value.session_id) {
                router.visit(route('chat'));
            }
            showDeleteModal.value = false;
            sessionToDelete.value = null;
        },
        preserveScroll: true,
        only: ['sessions'],
    });
};
</script>

<template>
    <Head :title="$t('Chat IA')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ $t('Chat IA') }}
            </h2>
        </template>

        <div class="flex h-[calc(100vh-70px)] overflow-hidden">
            <!-- Sidebar -->
            <ChatSidebar
                :sessions="sessions"
                :current-session-id="sessionId"
                @new-chat="createNewConversation"
                @pin="pinSession"
                @edit="openEditModal"
                @delete="confirmDeletion"
            />

            <!-- Main Chat Area -->
            <div class="flex-1 flex flex-col overflow-hidden">
                <!-- Header Chat -->
                <div class="flex items-center justify-between px-8 py-4 border-b border-slate-200 dark:border-white/5 bg-white/30 dark:bg-transparent backdrop-blur-md">
                    <div class="flex items-center gap-4">
                        <div class="relative">
                            <img :alt="agent.description" class="h-12 w-12 rounded-xl object-cover ring-2 ring-white/10" :src="agent.avatar">
                            <div class="absolute -bottom-1 -right-1 h-3.5 w-3.5 rounded-full bg-emerald-500 border-2 border-[#0f172a]">
                            </div>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold leading-none text-slate-800 dark:text-slate-100">{{ agent.name }}</h3>
                            <p class="text-xs text-[#64748b] font-medium mt-1">{{ agent.description }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button class="flex h-10 px-4 items-center gap-2 rounded-xl bg-[#00aeef]/10 dark:bg-white/5 hover:bg-[#00aeef]/20 dark:hover:bg-white/10 transition-colors text-[#00aeef] dark:text-slate-200 border border-[#00aeef]/20 dark:border-white/5 cursor-not-allowed shadow-sm dark:shadow-none">
                            <Download class="w-4 h-4" />
                            <span class="text-xs font-bold">{{ $t('Export') }}</span>
                        </button>
                    </div>
                </div>

                <div class="flex-1 flex flex-col h-full overflow-hidden p-2">
                    <!-- Empty state -->
                    <div v-if="!sessionId && messages.length === 0" class="flex-1 flex items-center justify-center">
                        <div class="text-center text-gray-500">
                            <p>{{ $t('Start a new conversation') }}</p>
                        </div>
                    </div>
                    
                    <!-- Messages -->
                    <ChatMessageList
                        v-else
                        ref="chatContainer"
                        :messages="messages"
                        :is-processing="isProcessing"
                        :agent="agent"
                    />

                    <!-- Input -->                    
                    <ChatInput
                        v-model="userInput"
                        :is-processing="isProcessing"
                        @send="sendMessage"
                    />
                </div>
            </div>
        </div>

        <!-- Edit Title Modal -->
        <EditSessionModal
            :show="showEditModal"
            :session="editingSession"
            @close="showEditModal = false"
            @confirm="updateTitle"
        />

        <!-- Delete Confirmation Modal -->
        <ConfirmationModal
            :show="showDeleteModal"
            :title="$t('Are you sure you want to delete this conversation?')"
            :message="$t('This action cannot be undone and the conversation will be moved to the trash.')"
            :confirm-text="$t('Delete Conversation')"
            :cancel-text="$t('Cancel')"
            @close="showDeleteModal = false"
            @confirm="deleteSession"
        />
    </AuthenticatedLayout>
</template>
