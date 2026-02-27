<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref, onMounted, nextTick } from 'vue';
import axios from 'axios';
import { useTranslation } from '@/Composables/useTranslation';
import ChatSidebar from '@/Components/Chat/ChatSidebar.vue';
import ChatMessageList from '@/Components/Chat/ChatMessageList.vue';
import ChatInput from '@/Components/Chat/ChatInput.vue';
import EditSessionModal from '@/Components/Chat/EditSessionModal.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';

const { __ } = useTranslation();

const props = defineProps({
    sessions: Array,
    currentSessionId: String,
    initialMessages: Array,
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
            text: __('Hello! I am your AI assistant. How can I help you today?'),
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
            text: __('Sorry, I encountered an error communicating with the server.'),
            isUser: false,
            timestamp: new Date(),
            isError: true,
        });
    } finally {
        isProcessing.value = false;
        await scrollToBottom();
    }
};

const createNewChat = () => router.visit(route('chat'));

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
    <Head title="Chat IA" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ __('Chat IA') }}
            </h2>
        </template>

        <div class="h-[calc(100vh-190px)] min-h-[500px]">
            <div class="w-full mx-auto h-full">
                <div class="flex h-full gap-4 overflow-hidden">
                    
                    <!-- Sidebar -->
                    <ChatSidebar
                        :sessions="sessions"
                        :current-session-id="sessionId"
                        @new-chat="createNewChat"
                        @pin="pinSession"
                        @edit="openEditModal"
                        @delete="confirmDeletion"
                    />

                    <!-- Main Chat Area -->
                    <div class="flex-1 bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg flex flex-col overflow-hidden border border-gray-200 dark:border-gray-700">
                        <div class="p-6 flex flex-col h-full overflow-hidden">
                            <!-- Empty state -->
                            <div v-if="!sessionId && messages.length === 0" class="flex-1 flex items-center justify-center">
                                <div class="text-center text-gray-500">
                                    <p>{{ __('Start a new conversation') }}</p>
                                </div>
                            </div>
                            
                            <!-- Messages -->
                            <ChatMessageList
                                v-else
                                ref="chatContainer"
                                :messages="messages"
                                :is-processing="isProcessing"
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
            :title="__('Are you sure you want to delete this conversation?')"
            :message="__('This action cannot be undone and the conversation will be moved to the trash.')"
            :confirm-text="__('Delete Conversation')"
            :cancel-text="__('Cancel')"
            @close="showDeleteModal = false"
            @confirm="deleteSession"
        />
    </AuthenticatedLayout>
</template>
