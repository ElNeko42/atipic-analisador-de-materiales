<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, usePage, router, Link } from '@inertiajs/vue3';
import { ref, onMounted, nextTick } from 'vue';
import axios from 'axios';
import Modal from '@/Components/Modal.vue';
import TextInput from '@/Components/TextInput.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';

const props = defineProps({
    sessions: Array,
    currentSessionId: String,
    initialMessages: Array
});

const page = usePage();
const __ = (key) => page.props.translations[key] || key;

const messages = ref(props.initialMessages || []);
const userInput = ref('');
const isProcessing = ref(false);
const chatContainer = ref(null);
const sessionId = ref(props.currentSessionId || null);
const hasInteracted = ref(false);

// Modal and Session Management
const activeMenu = ref(null);
const editingSession = ref(null);
const showEditModal = ref(false);
const newTitle = ref('');

const sessionToDelete = ref(null);
const showDeleteModal = ref(false);

const toggleMenu = (e, id) => {
    e.preventDefault();
    e.stopPropagation();
    activeMenu.value = activeMenu.value === id ? null : id;
};

// Close menu when clicking outside
onMounted(() => {
    window.addEventListener('click', () => activeMenu.value = null);
});

const pinSession = (session) => {
    activeMenu.value = null;
    router.post(route('chat.pin', session.session_id), {}, {
        preserveScroll: true,
        only: ['sessions']
    });
};

const openEditModal = (session) => {
    activeMenu.value = null;
    editingSession.value = session;
    newTitle.value = session.title || session.session_id;
    showEditModal.value = true;
};

const updateTitle = () => {
    if (!editingSession.value) return;
    
    router.patch(route('chat.update', editingSession.value.session_id), {
        title: newTitle.value
    }, {
        onSuccess: () => {
            showEditModal.value = false;
            editingSession.value = null;
        },
        preserveScroll: true,
        only: ['sessions']
    });
};

const confirmDeletion = (session) => {
    activeMenu.value = null;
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
        only: ['sessions']
    });
};

const generateSessionId = () => {
    return 'sess_' + Math.random().toString(36).substr(2, 9);
};

onMounted(async () => {
    // If no session ID provided, generate a new one
    if (!sessionId.value) {
        sessionId.value = generateSessionId();
        // Add initial greeting only for new sessions
        messages.value.push({
            id: Date.now(),
            text: __('Hello! I am your AI assistant. How can I help you today?'),
            isUser: false,
            timestamp: new Date()
        });
    } else {
        await scrollToBottom();
    }
});

const scrollToBottom = async () => {
    await nextTick();
    if (chatContainer.value) {
        chatContainer.value.scrollTop = chatContainer.value.scrollHeight;
    }
};

const sendMessage = async () => {
    const text = userInput.value.trim();
    if (!text || isProcessing.value) return;

    // Add user message
    messages.value.push({
        id: Date.now(),
        text: text,
        isUser: true,
        timestamp: new Date()
    });

    hasInteracted.value = true;
    userInput.value = '';
    isProcessing.value = true;
    await scrollToBottom();

    try {
        const response = await axios.post(route('chat.send'), {
            message: text,
            sessionId: sessionId.value
        });
        
        // Handle N8N response structure
        // Assuming n8n returns { output: "text response", ... } 
        // Or if it returns nested structure from your example
        let botText = '';
        const data = response.data;
        
        if (data.output && typeof data.output === 'string') {
            botText = data.output;
        } else if (data.output && data.output.output) {
             botText = data.output.output;
        } else {
            botText = JSON.stringify(data);
        }

        messages.value.push({
            id: Date.now() + 1,
            text: botText,
            isUser: false,
            timestamp: new Date(),
            metadata: data.metadata || {}
        });
        
        // Refresh page silently to update sidebar if it's a new session
        if (!props.currentSessionId) {
             router.visit(route('chat.show', sessionId.value), {
                preserveState: true,
                preserveScroll: true,
                only: ['sessions']
             });
        }

    } catch (error) {
        console.error('Chat error:', error);
        messages.value.push({
            id: Date.now() + 1,
            text: __('Sorry, I encountered an error communicating with the server.'),
            isUser: false,
            timestamp: new Date(),
            isError: true
        });
    } finally {
        isProcessing.value = false;
        await scrollToBottom();
    }
};

const createNewChat = () => {
   router.visit(route('chat'));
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

        <div class="py-6">
            <div class="mx-auto max-w-[95%] sm:px-4 lg:px-6 h-[calc(100vh-10rem)]">
                <div class="flex h-full gap-4 overflow-hidden">
                    
                    <!-- Sidebar: Conversations List -->
                    <div class="w-1/4 lg:w-1/5 bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg flex flex-col overflow-hidden">
                        <div class="p-4 border-b border-gray-200 dark:border-gray-700">
                            <button 
                                @click="createNewChat"
                                class="w-full px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 transition-colors flex items-center justify-center gap-2 cursor-pointer"
                            >
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" clip-rule="evenodd" />
                                </svg>
                                {{ __('New Chat') }}
                            </button>
                        </div>
                        <div class="flex-1 overflow-y-auto p-2 space-y-1">
                            <template v-for="(session, index) in sessions" :key="session.id">
                                <!-- Divider between pinned and unpinned -->
                                <div 
                                    v-if="index > 0 && sessions[index-1].is_pinned && !session.is_pinned"
                                    class="my-2 border-b border-gray-200 dark:border-gray-700"
                                ></div>

                                <div class="group relative">
                                    <Link 
                                        :href="route('chat.show', session.session_id)"
                                        class="block p-3 rounded-md transition-colors pr-10"
                                        :class="session.session_id === sessionId 
                                            ? 'bg-indigo-50 dark:bg-indigo-900/20 border-l-4 border-indigo-500' 
                                            : 'hover:bg-gray-100 dark:hover:bg-gray-700'"
                                    >
                                        <div class="flex items-center gap-2">
                                            <svg v-if="session.is_pinned" xmlns="http://www.w3.org/2000/svg" class="h-3 w-3 text-indigo-500" viewBox="0 0 20 20" fill="currentColor">
                                                <path d="M11.013 7.962a5.15 5.15 0 012.206-2.057 10.556 10.556 0 00-2.852-2.852 5.15 5.15 0 01-2.057 2.206l-1.57.785L3.716 3.018a.75.75 0 00-1.06 1.06l3.024 3.024-1.57 3.14a.75.75 0 00.128.847l3.803 3.803a.75.75 0 00.847.128l3.14-1.57 3.024 3.024a.75.75 0 101.06-1.06l-3.024-3.024.785-1.57z" />
                                            </svg>
                                            <div class="text-sm font-medium text-gray-900 dark:text-gray-100 truncate flex-1">
                                                {{ session.title || session.session_id }}
                                            </div>
                                        </div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                            {{ new Date(session.updated_at).toLocaleDateString() }}
                                        </div>
                                    </Link>

                                    <!-- Actions Menu Button -->
                                    <button 
                                        @click="(e) => toggleMenu(e, session.id)"
                                        class="absolute right-2 top-3 p-1 rounded-full text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 opacity-0 group-hover:opacity-100 transition-opacity z-10"
                                    >
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                            <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z" />
                                        </svg>
                                    </button>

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
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z" />
                                            </svg>
                                            {{ session.is_pinned ? __('Unpin') : __('Pin') }}
                                        </button>
                                        <button 
                                            @click="openEditModal(session)"
                                            class="w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-600 flex items-center gap-2"
                                        >
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                            {{ __('Edit') }}
                                        </button>
                                        <button 
                                            @click="confirmDeletion(session)"
                                            class="w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20 flex items-center gap-2"
                                        >
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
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

                    <!-- Main Chat Area -->
                    <div class="flex-1 bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg flex flex-col overflow-hidden">
                        <div class="p-6 flex flex-col h-full">
                            <!-- Helper for new chat -->
                            <div v-if="!sessionId && messages.length === 0" class="flex-1 flex items-center justify-center">
                                <div class="text-center text-gray-500">
                                    <p>{{ __('Start a new conversation') }}</p>
                                </div>
                            </div>
                            
                            <!-- Chat Messages -->
                            <div 
                                v-else
                                ref="chatContainer"
                                class="flex-1 overflow-y-auto p-4 bg-gray-50 dark:bg-gray-900 rounded-md mb-4 border border-gray-200 dark:border-gray-700 space-y-4"
                            >
                                <div 
                                    v-for="msg in messages" 
                                    :key="msg.id"
                                    class="flex"
                                    :class="msg.isUser ? 'justify-end' : 'justify-start'"
                                >
                                    <div 
                                        class="max-w-[80%] rounded-lg px-4 py-2"
                                        :class="[
                                            msg.isUser 
                                                ? 'bg-indigo-600 text-white' 
                                                : msg.isError 
                                                    ? 'bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-200'
                                                    : 'bg-white dark:bg-gray-700 text-gray-800 dark:text-gray-200 shadow-sm'
                                        ]"
                                    >
                                        <div class="text-sm whitespace-pre-wrap">{{ msg.text }}</div>
                                        
                                        <!-- Optional Metadata display -->
                                        <div v-if="!msg.isUser && msg.metadata && msg.metadata.references && msg.metadata.references.length" class="mt-2 pt-2 border-t border-gray-200 dark:border-gray-600">
                                            <div class="text-xs font-semibold mb-1 opacity-70">{{ __('Sources:') }}</div>
                                            <div class="flex flex-wrap gap-1">
                                                <span 

        <!-- Edit Title Modal -->
        <Modal :show="showEditModal" @close="showEditModal = false">
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                    {{ __('Edit Conversation Title') }}
                </h2>

                <div class="mt-4">
                    <TextInput
                        v-model="newTitle"
                        type="text"
                        class="mt-1 block w-full"
                        :placeholder="__('New Title')"
                        @keyup.enter="updateTitle"
                    />
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <SecondaryButton @click="showEditModal = false">
                        {{ __('Cancel') }}
                    </SecondaryButton>
                    <PrimaryButton @click="updateTitle">
                        {{ __('Save') }}
                    </PrimaryButton>
                </div>
            </div>
        </Modal>
                                                    v-for="(ref, idx) in msg.metadata.references" 
                                                    :key="idx"
                                                    class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 dark:bg-gray-600 text-gray-800 dark:text-gray-200"
                                                >
                                                    {{ ref.name || ref.file_name || 'Source ' + (idx+1) }}
                                                </span>
                                            </div>
                                        </div>

                                        <div 
                                            class="text-xs mt-1 text-right opacity-70"
                                            :class="msg.isUser ? 'text-indigo-100' : 'text-gray-500 dark:text-gray-400'"
                                        >
                                            {{ new Date(msg.timestamp).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}
                                        </div>
                                    </div>
                                </div>
                                
                                <div v-if="isProcessing" class="flex justify-start">
                                    <div class="bg-gray-200 dark:bg-gray-700 rounded-lg px-4 py-2 animate-pulse">
                                        <span class="text-gray-500 dark:text-gray-400 text-sm">...</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Input Area -->
                            <div class="flex gap-2">
                                <input 
                                    type="text" 
                                    v-model="userInput"
                                    @keyup.enter="sendMessage"
                                    class="flex-1 rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:opacity-50" 
                                    :placeholder="__('Type your message here...')"
                                    :disabled="isProcessing"
                                >
                                <button 
                                    @click="sendMessage"
                                    :disabled="isProcessing || !userInput.trim()"
                                    class="px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center min-w-[80px]"
                                >
                                    <span v-if="!isProcessing">{{ __('Send') }}</span>
                                    <span v-else>
                                        <svg class="animate-spin h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Edit Title Modal -->
        <Modal :show="showEditModal" @close="showEditModal = false">
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                    {{ __('Edit Conversation Title') }}
                </h2>

                <div class="mt-4">
                    <TextInput
                        v-model="newTitle"
                        type="text"
                        class="mt-1 block w-full"
                        :placeholder="__('New Title')"
                        @keyup.enter="updateTitle"
                    />
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <SecondaryButton @click="showEditModal = false">
                        {{ __('Cancel') }}
                    </SecondaryButton>
                    <PrimaryButton @click="updateTitle">
                        {{ __('Save') }}
                    </PrimaryButton>
                </div>
            </div>
        </Modal>

        <!-- Delete Confirmation Modal -->
        <Modal :show="showDeleteModal" @close="showDeleteModal = false">
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                    {{ __('Are you sure you want to delete this conversation?') }}
                </h2>

                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    {{ __('This action cannot be undone and the conversation will be moved to the trash.') }}
                </p>

                <div class="mt-6 flex justify-end gap-3">
                    <SecondaryButton @click="showDeleteModal = false">
                        {{ __('Cancel') }}
                    </SecondaryButton>
                    <DangerButton @click="deleteSession">
                        {{ __('Delete Conversation') }}
                    </DangerButton>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
