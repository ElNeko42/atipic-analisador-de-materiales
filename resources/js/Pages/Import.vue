<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref, onMounted, nextTick } from 'vue';
import axios from 'axios';
import { trans } from 'laravel-vue-i18n';
import ImportSidebar from '@/Components/Import/ImportSidebar.vue';
import ChatMessageList from '@/Components/Chat/ChatMessageList.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import { CloudUpload, Paperclip, Send, Loader2 } from 'lucide-vue-next';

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
const selectedFile = ref(null);
const fileInput = ref(null);

// ── Modal State ──────────────────────────────────────────────────────────────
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
const generateSessionId = () => 'imp_' + Math.random().toString(36).substr(2, 9);

const scrollToBottom = async () => {
    await nextTick();
    if (chatContainer.value) {
        chatContainer.value.scrollTop = chatContainer.value.scrollHeight;
    }
};

// ── File handling ────────────────────────────────────────────────────────────
const triggerFileInput = () => {
    fileInput.value.click();
};

const handleFileChange = (e) => {
    const file = e.target.files[0];
    if (file) {
        selectedFile.value = file;
    }
};

const removeFile = () => {
    selectedFile.value = null;
    if (fileInput.value) {
        fileInput.value.value = '';
    }
};

// ── Send message / file ──────────────────────────────────────────────────────
const sendMessage = async () => {
    const text = userInput.value.trim();
    const isNewSession = !props.currentSessionId || messages.value.length <= 1;
    
    if (isProcessing.value) return;
    if (isNewSession && !selectedFile.value) return;
    if (!isNewSession && !text) return;

    const userMsgText = selectedFile.value
        ? (text || trans('File uploaded:') + ' ' + selectedFile.value.name)
        : text;

    messages.value.push({
        id: Date.now(),
        text: userMsgText,
        isUser: true,
        timestamp: new Date(),
    });

    if (selectedFile.value && text) {
        messages.value.push({
            id: Date.now() + 0.5,
            text: '📎 ' + selectedFile.value.name,
            isUser: true,
            timestamp: new Date(),
            isAttachment: true,
        });
    }

    const currentText = text;
    const currentFile = selectedFile.value;
    userInput.value = '';
    selectedFile.value = null;
    if (fileInput.value) fileInput.value.value = '';

    isProcessing.value = true;
    await scrollToBottom();

    try {
        const formData = new FormData();
        formData.append('sessionId', sessionId.value);
        if (currentText) formData.append('message', currentText);
        if (currentFile) formData.append('file', currentFile);

        const response = await axios.post(route('import.send'), formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });

        const data = response.data;
        let botText = '';

        if (data.output && typeof data.output === 'string') {
            botText = data.output;
        } else if (data.output?.output) {
            botText = data.output.output;
        } else if (data.message) {
            botText = data.message;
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
            router.visit(route('import.show', sessionId.value), {
                preserveState: true,
                preserveScroll: true,
                only: ['sessions'],
            });
        }
    } catch (error) {
        console.error('Import error:', error);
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

const createNewImport = () => router.visit(route('import'));

// ── Sidebar Actions ──────────────────────────────────────────────────────────
const confirmDeletion = (session) => {
    sessionToDelete.value = session;
    showDeleteModal.value = true;
};

const deleteSession = () => {
    if (!sessionToDelete.value) return;

    router.delete(route('import.destroy', sessionToDelete.value.session_id), {
        onSuccess: () => {
            if (sessionId.value === sessionToDelete.value.session_id) {
                router.visit(route('import'));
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
    <Head :title="$t('Import Data')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ $t('Import Data') }}
            </h2>
        </template>

        <div class="flex h-[calc(100vh-70px)] overflow-hidden">
            <!-- Sidebar -->
            <ImportSidebar
                :sessions="sessions"
                :current-session-id="sessionId"
                @new-import="createNewImport"
                @delete="confirmDeletion"
            />

            <!-- Main Area -->
            <div class="flex-1 flex flex-col overflow-hidden">
                <!-- Header -->
                <div class="flex items-center justify-between px-8 py-4 border-b border-slate-200 dark:border-white/5 bg-white/30 dark:bg-transparent backdrop-blur-md">
                    <div class="flex items-center gap-4">
                        <div class="relative">
                            <img :alt="agent.description" class="h-12 w-12 rounded-xl object-cover ring-2 ring-white/10" :src="props.agent.avatar">
                            <div class="absolute -bottom-1 -right-1 h-3.5 w-3.5 rounded-full bg-emerald-500 border-2 border-[#0f172a]"></div>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold leading-none text-slate-800 dark:text-slate-100">{{ props.agent.name }}</h3>
                            <p class="text-xs text-[#64748b] font-medium mt-1">{{ props.agent.description }}</p>
                        </div>
                    </div>
                </div>

                <div class="flex-1 flex flex-col h-full overflow-hidden p-2">
                    <!-- Empty state -->
                    <div v-if="!sessionId && messages.length === 0" class="flex-1 flex items-center justify-center">
                        <div class="text-center text-gray-500">
                            <CloudUpload class="h-12 w-12 mx-auto mb-4 opacity-50" />
                            <p>{{ $t('Start by uploading a document to process suppliers and materials.') }}</p>
                        </div>
                    </div>

                    <!-- Messages -->
                    <ChatMessageList
                        v-else
                        ref="chatContainer"
                        :messages="messages"
                        :is-processing="isProcessing"
                        :agent="props.agent"
                    />

                    <!-- Input area -->
                    <div class="px-4 md:px-8 pb-4 pt-6 w-full">
                        <!-- File indicator -->
                        <div v-if="selectedFile" class="max-w-5xl mx-auto mb-2">
                            <div class="inline-flex items-center gap-2 px-3 py-1.5 bg-indigo-100 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 rounded-lg text-xs">
                                <Paperclip class="w-3.5 h-3.5" />
                                <span class="truncate max-w-xs">{{ selectedFile.name }}</span>
                                <button @click="removeFile" class="ml-1 hover:text-red-500 transition-colors">&times;</button>
                            </div>
                        </div>

                        <div class="relative max-w-5xl mx-auto w-full">
                            <!-- Left Icons -->
                            <div class="absolute left-4 top-1/2 -translate-y-1/2 flex gap-2">
                                <template v-if="!props.currentSessionId || messages.length <= 1">
                                    <input 
                                        type="file" 
                                        ref="fileInput" 
                                        class="hidden" 
                                        accept=".xlsx,.xls,.pdf"
                                        @change="handleFileChange"
                                    >
                                    <button 
                                        type="button" 
                                        @click="triggerFileInput"
                                        class="flex h-8 w-8 items-center justify-center rounded-lg hover:bg-gray-200 dark:hover:bg-white/5 text-gray-500 transition-colors"
                                        :title="$t('Attach document')"
                                    >
                                        <Paperclip class="w-5 h-5" />
                                    </button>
                                </template>
                            </div>

                            <!-- Input -->
                            <input 
                                type="text" 
                                v-model="userInput"
                                @keyup.enter="sendMessage"
                                class="w-full h-16 bg-gray-100 dark:bg-white/5 border border-gray-200 dark:border-white/10 rounded-2xl pr-20 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/50 focus:border-indigo-500/50 transition-all placeholder:text-gray-500 dark:placeholder:text-gray-400"
                                :class="(!props.currentSessionId || messages.length <= 1) ? 'pl-16' : 'pl-6'"
                                :placeholder="(!props.currentSessionId || messages.length <= 1) ? $t('Upload a file or type a message...') : $t('Type your message here...')"
                                :disabled="isProcessing"
                            >

                            <!-- Right Action (Send) -->
                            <div class="absolute right-3 top-1/2 -translate-y-1/2 flex items-center gap-2">
                                <button 
                                    type="button"
                                    @click="sendMessage"
                                    :disabled="isProcessing || ((!props.currentSessionId || messages.length <= 1) && !selectedFile) || (props.currentSessionId && messages.length > 1 && !userInput.trim())"
                                    class="flex h-10 w-10 items-center justify-center rounded-xl bg-[#64748b] text-white shadow-lg shadow-[#64748b]/20 hover:scale-105 transition-all active:scale-95 group disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:scale-100"
                                >
                                    <span v-if="!isProcessing">
                                        <Send class="w-5 h-5 group-hover:rotate-12 transition-transform" />
                                    </span>
                                    <span v-else>
                                        <Loader2 class="animate-spin w-5 h-5" />
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation Modal -->
        <ConfirmationModal
            :show="showDeleteModal"
            :title="$t('Are you sure you want to delete this import?')"
            :message="$t('This action cannot be undone and the import session will be moved to the trash.')"
            :confirm-text="$t('Delete Import')"
            :cancel-text="$t('Cancel')"
            @close="showDeleteModal = false"
            @confirm="deleteSession"
        />
    </AuthenticatedLayout>
</template>
