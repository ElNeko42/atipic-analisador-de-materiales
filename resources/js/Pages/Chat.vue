<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import axios from 'axios';
import { trans } from 'laravel-vue-i18n';
import ChatSidebar from '@/Components/Chat/ChatSidebar.vue';
import ChatMessageList from '@/Components/Chat/ChatMessageList.vue';
import ChatInput from '@/Components/Chat/ChatInput.vue';
import EditSessionModal from '@/Components/Chat/EditSessionModal.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import { useChatScroll } from '@/Composables/useChatScroll';
import { useChatFormatting } from '@/Composables/useChatFormatting';
import { useChatSession } from '@/Composables/useChatSession';
import { useMarkdown } from '@/Composables/useMarkdown.js';

const props = defineProps({
    sessions:         Array,
    currentSessionId: String,
    initialMessages:  Array,
    agent: {
        type:     Object,
        required: true,
    },
});

const {
    scroller,
    scrollToBottom,
    scrollToUserMessage,
    scrollDuringTyping,
    scrollAfterResponse,
    scrollOnSend,
    handleUserScroll,
} = useChatScroll();

const messageListRef = ref(null);

const { displayMessageLineByLine, activeTypingInterval } = useChatFormatting();
const { renderMarkdown } = useMarkdown();

const {
    sessionId,
    makeMsgId,
    makeHexSessionId,
} = useChatSession({
    initialSessionId: props.currentSessionId,
    initialMessages:  props.initialMessages,
});

const messages         = ref(
    (props.initialMessages || []).map(m => ({ ...m, displayLines: [], animate: false }))
);
const userInput        = ref('');
const loading          = ref(false);
const loadingMessageId = ref(null);
const lastUserMsgId    = ref(null);
const messageInput     = ref(null);

const editingSession  = ref(null);
const showEditModal   = ref(false);
const sessionToDelete = ref(null);
const showDeleteModal = ref(false);

const copiedMessageId = ref(null);
let copyTimer = null;

const canSend = computed(() => !loading.value && userInput.value.trim().length > 0);

onMounted(async () => {
    scroller.value = messageListRef.value.$el;

    if (!sessionId.value) {
        sessionId.value = makeHexSessionId();
        messages.value.push({
            id:           makeMsgId(),
            role:         'assistant',
            content:      props.agent.welcome_message,
            timestamp:    new Date(),
            metadata:     { suggestions: [] },
            displayLines: props.agent.welcome_message.split('\n'),
            animate:      false,
        });
    } else {
        await scrollToBottom(true);
    }
    focusInput();
});

onBeforeUnmount(() => {
    if (copyTimer) clearTimeout(copyTimer);
});

function focusInput() {
    setTimeout(() => {
        const ref = messageInput.value;
        if (!ref) return;
        if (typeof ref.focus === 'function') {
            ref.focus();
            return;
        }
        const el = ref.$el ?? null;
        if (!el) return;
        if (typeof el.focus === 'function' && el.tagName?.match(/^(INPUT|TEXTAREA)$/)) {
            el.focus();
            return;
        }
        el.querySelector?.('textarea, input')?.focus?.();
    }, 50);
}

function markCopied(msgId) {
    copiedMessageId.value = msgId;
    if (copyTimer) clearTimeout(copyTimer);
    copyTimer = setTimeout(() => {
        copiedMessageId.value = null;
    }, 2000);
}

async function copyMessage(msg) {
    if (!msg?.content) return;

    const plain = msg.content;
    const html  = `<meta charset="utf-8">${renderMarkdown(plain)}`;

    try {
        if (navigator.clipboard && typeof window.ClipboardItem !== 'undefined') {
            const item = new ClipboardItem({
                'text/html':  new Blob([html],  { type: 'text/html' }),
                'text/plain': new Blob([plain], { type: 'text/plain' }),
            });
            await navigator.clipboard.write([item]);
            markCopied(msg.id);
            return;
        }
    } catch {
    }

    try {
        await navigator.clipboard.writeText(plain);
        markCopied(msg.id);
    } catch {
    }
}

async function sendMessage(text = null) {
    const messageText = (text ?? userInput.value).trim();
    if (!messageText || loading.value) return;

    const userMsgId = makeMsgId();
    lastUserMsgId.value = userMsgId;

    messages.value.push({
        id:           userMsgId,
        role:         'user',
        content:      messageText,
        timestamp:    new Date(),
        metadata:     { suggestions: [] },
        displayLines: messageText.split('\n'),
        animate:      false,
    });

    userInput.value = '';
    loading.value   = true;
    await scrollOnSend();

    const assistantMsgId = makeMsgId();
    messages.value.push({
        id:           assistantMsgId,
        role:         'assistant',
        content:      '',
        timestamp:    new Date(),
        metadata:     { suggestions: [] },
        displayLines: [],
        animate:      false,
    });
    loadingMessageId.value = assistantMsgId;
    scrollToBottom(true);

    try {
        const response = await axios.post(route('chat.send'), {
            message:   messageText,
            sessionId: sessionId.value,
        });

        const data = response.data;

        if (data.message_status === 'error') {
            applyError(assistantMsgId, data.error, data.error_code, data.is_retryable);
            loading.value          = false;
            loadingMessageId.value = null;
            scrollToBottom(true);
            focusInput();
            return;
        }

        const botText     = typeof data.output === 'string' ? data.output : JSON.stringify(data.output || data);
        const suggestions = Array.isArray(data.metadata?.suggestions) ? data.metadata.suggestions : [];

        const assistantMsg = messages.value.find(m => m.id === assistantMsgId);
        if (assistantMsg) assistantMsg.metadata = { suggestions };

        scrollToUserMessage(assistantMsgId, true);

        displayMessageLineByLine(
            assistantMsgId,
            botText,
            messages.value,
            () => scrollDuringTyping(),
            async () => {
                loading.value          = false;
                loadingMessageId.value = null;
                await scrollAfterResponse(lastUserMsgId.value);
                focusInput();
            }
        );

        if (!props.currentSessionId) {
            router.visit(route('chat.show', sessionId.value), {
                preserveState:  true,
                preserveScroll: true,
                only:           ['sessions'],
            });
        }
    } catch (error) {
        const serverError = error.response?.data;
        const msg  = serverError?.message_status === 'error'
            ? serverError.error
            : trans('Sorry, I encountered an error communicating with the server.');
        const code = serverError?.error_code ?? 'UNEXPECTED_ERROR';
        const retry = serverError?.is_retryable ?? true;

        applyError(assistantMsgId, msg, code, retry);
        loading.value          = false;
        loadingMessageId.value = null;
        scrollToBottom(true);
        focusInput();
    }
}

function applyError(msgId, text, errorCode = null, isRetryable = false) {
    const msg = messages.value.find(m => m.id === msgId);
    if (!msg) return;
    msg.content      = text || trans('Unknown error.');
    msg.displayLines = [msg.content];
    msg.animate      = false;
    msg.error        = { code: errorCode, isRetryable };
}

function retryLastMessage() {
    if (loading.value) return;

    for (let i = messages.value.length - 1; i >= 0; i--) {
        if (messages.value[i].role === 'assistant' && messages.value[i].error) {
            messages.value.splice(i, 1);
            break;
        }
    }

    for (let i = messages.value.length - 1; i >= 0; i--) {
        if (messages.value[i].role === 'user') {
            sendMessage(messages.value[i].content);
            return;
        }
    }
}

function handleSuggestion(query) {
    if (loading.value) return;
    sendMessage(query);
}

const createNewConversation = () => router.visit(route('chat'));

const pinSession = (session) => {
    router.post(route('chat.pin', session.session_id), {}, {
        preserveScroll: true, only: ['sessions'],
    });
};

const openEditModal = (session) => {
    editingSession.value = session;
    showEditModal.value  = true;
};

const updateTitle = (newTitle) => {
    if (!editingSession.value) return;
    router.patch(route('chat.update', editingSession.value.session_id), { title: newTitle }, {
        onSuccess: () => { showEditModal.value = false; editingSession.value = null; },
        preserveScroll: true, only: ['sessions'],
    });
};

const confirmDeletion = (session) => {
    sessionToDelete.value = session;
    showDeleteModal.value  = true;
};

const deleteSession = () => {
    if (!sessionToDelete.value) return;
    router.delete(route('chat.destroy', sessionToDelete.value.session_id), {
        onSuccess: () => {
            if (sessionId.value === sessionToDelete.value.session_id) router.visit(route('chat'));
            showDeleteModal.value  = false;
            sessionToDelete.value  = null;
        },
        preserveScroll: true, only: ['sessions'],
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
            <ChatSidebar
                :sessions="sessions"
                :current-session-id="sessionId"
                @new-chat="createNewConversation"
                @pin="pinSession"
                @edit="openEditModal"
                @delete="confirmDeletion"
            />

            <div class="flex-1 flex flex-col overflow-hidden">
                <div class="flex items-center px-8 py-4 border-b border-slate-200 dark:border-white/5 bg-white/30 dark:bg-transparent backdrop-blur-md">
                    <div class="flex items-center gap-4">
                        <div class="relative">
                            <img :alt="agent.description" class="h-12 w-12 rounded-xl object-cover ring-2 ring-white/10" :src="agent.avatar">
                            <div class="absolute -bottom-1 -right-1 h-3.5 w-3.5 rounded-full bg-emerald-500 border-2 border-[#0f172a]"></div>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold leading-none text-slate-800 dark:text-slate-100">{{ agent.name }}</h3>
                            <p class="text-xs text-[#64748b] font-medium mt-1">{{ agent.description }}</p>
                        </div>
                    </div>
                </div>

                <div class="flex-1 flex flex-col h-full overflow-hidden p-2">
                    <ChatMessageList
                        ref="messageListRef"
                        :messages="messages"
                        :loading="loading"
                        :loading-message-id="loadingMessageId"
                        :agent="agent"
                        :copied-message-id="copiedMessageId"
                        @scroll="handleUserScroll"
                        @retry="retryLastMessage"
                        @suggestion="handleSuggestion"
                        @copy="copyMessage"
                    />

                    <ChatInput
                        ref="messageInput"
                        v-model="userInput"
                        :is-processing="loading"
                        @send="sendMessage()"
                    />
                </div>
            </div>
        </div>

        <EditSessionModal
            :show="showEditModal"
            :session="editingSession"
            @close="showEditModal = false"
            @confirm="updateTitle"
        />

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
