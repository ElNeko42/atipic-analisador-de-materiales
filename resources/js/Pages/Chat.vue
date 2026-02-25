<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, usePage, router } from '@inertiajs/vue3';
import { ref, onMounted, nextTick, onBeforeUnmount } from 'vue';

const page = usePage();
const __ = (key) => page.props.translations[key] || key;

const messages = ref([]);
const userInput = ref('');
const isProcessing = ref(false);
const chatContainer = ref(null);
const sessionId = ref(null);
const hasInteracted = ref(false);
let removeRouterListener = null;
const generateSessionId = () => {
    return 'sess_' + Math.random().toString(36).substr(2, 9);
};

const handleBeforeUnload = (e) => {
    if (hasInteracted.value) {
        e.preventDefault();
        e.returnValue = '';
    }
};

onMounted(() => {
    sessionId.value = generateSessionId();
    // Add initial greeting
    messages.value.push({
        id: Date.now(),
        text: __('Hello! I am your AI assistant. How can I help you today?'),
        isUser: false,
        timestamp: new Date()
    });

    window.addEventListener('beforeunload', handleBeforeUnload);

    removeRouterListener = router.on('before', (event) => {
        if (hasInteracted.value) {
            if (!confirm(__('You have an active conversation. If you leave, you will lose your progress.'))) {
                event.preventDefault();
            }
        }
    });
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', handleBeforeUnload);
    if (removeRouterListener) removeRouterListener();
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

        // Add detailed response handling based on expected n8n structure
        // Assuming n8n returns { output: "text response" } or similiar
        // Adjust 'output' access based on your actual N8N workflow return node
        const botResponse = response.data.output || response.data.message || JSON.stringify(response.data);

        messages.value.push({
            id: Date.now() + 1,
            text: botResponse,
            isUser: false,
            timestamp: new Date()
        });
    } catch (error) {
        console.error('Chat error:', error);
        messages.value.push({
            id: Date.now() + 1,
            text: __('Sorry, I encountered an error communicating with the server.'),
            isUser: false,
            isError: true,
            timestamp: new Date()
        });
    } finally {
        isProcessing.value = false;
        await scrollToBottom();
    }
};
</script>

<template>
    <Head title="Chat IA" />

    <AuthenticatedLayout>
        <template #header>
            <h2
                class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200"
            >
                {{ __('Chat IA') }}
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div
                    class="overflow-hidden bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg"
                >
                    <div class="p-6 text-gray-900 dark:text-gray-100">
                        <div class="flex flex-col h-[60vh]">
                            <!-- Chat Area -->
                            <div 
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
                                        <div 
                                            class="text-xs mt-1 opacity-70"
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
                                    <span v-if="!isProcessing">{{ __('Envíar') }}</span>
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
    </AuthenticatedLayout>
</template>
