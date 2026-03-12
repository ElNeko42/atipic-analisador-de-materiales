<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref, computed, onMounted, nextTick } from 'vue';
import axios from 'axios';
import { trans } from 'laravel-vue-i18n';
import ImportSidebar from '@/Components/Import/ImportSidebar.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import { CloudUpload, Paperclip, Send, Loader2, X, AlertCircle } from 'lucide-vue-next';

const props = defineProps({
    sessions: Array,
    currentSessionId: String,
    initialMessages: Array,
    agent: { type: Object, required: true },
});

const escHtml = (s) => s
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');

const renderMarkdown = (raw) => {
    if (!raw) return '';

    const lines  = raw.split('\n');
    const out    = [];
    let inTable  = false;
    let inList   = false;
    let tableHead = true;

    const closeList  = () => { if (inList)  { out.push('</ul>');  inList  = false; } };
    const closeTable = () => { if (inTable) { out.push('</tbody></table>'); inTable = false; tableHead = true; } };

    const inline = (s) => s
        .replace(/\*\*(.+?)\*\*/g,  '<strong>$1</strong>')
        .replace(/\*(.+?)\*/g,      '<em>$1</em>')
        .replace(/`(.+?)`/g,        '<code>$1</code>')
        .replace(/~~(.+?)~~/g,      '<del>$1</del>');

    for (let i = 0; i < lines.length; i++) {
        const line = lines[i];

        if (/^---+$/.test(line.trim())) {
            closeList(); closeTable();
            out.push('<hr>');
            continue;
        }

        const h = line.match(/^(#{1,4})\s+(.*)/);
        if (h) {
            closeList(); closeTable();
            const lvl = h[1].length;
            const cls = [
                'text-base font-bold mt-4 mb-2 pb-1 border-b border-slate-200 dark:border-white/10',
                'text-sm font-semibold mt-3 mb-1.5 text-slate-600 dark:text-slate-300 uppercase tracking-wide',
                'text-sm font-semibold mt-2 mb-1',
                'text-xs font-semibold mt-2 mb-1',
            ][lvl - 1] || '';
            out.push(`<h${lvl} class="${cls}">${inline(escHtml(h[2]))}</h${lvl}>`);
            continue;
        }

        if (/^\|(.+\|)+$/.test(line.trim())) {
            const cells = line.trim().replace(/^\||\|$/g, '').split('|');

            if (cells.every(c => /^[-: ]+$/.test(c))) {
                if (inTable) {
                    out.push('</thead><tbody>');
                    tableHead = false;
                }
                continue;
            }

            if (!inTable) {
                closeList();
                out.push('<table class="w-full text-xs border-collapse my-2"><thead>');
                inTable = true;
                tableHead = true;
            }

            const tag   = tableHead ? 'th' : 'td';
            const trCls = tableHead
                ? 'bg-slate-50 dark:bg-white/5'
                : 'even:bg-slate-50/40 dark:even:bg-white/[0.02]';
            const tdCls = tableHead
                ? 'px-3 py-2 font-semibold text-left border border-slate-200 dark:border-white/10 whitespace-nowrap'
                : 'px-3 py-1.5 border border-slate-200 dark:border-white/10';

            out.push(`<tr class="${trCls}">${cells
                .map(c => `<${tag} class="${tdCls}">${inline(escHtml(c.trim()))}</${tag}>`)
                .join('')}</tr>`);
            continue;
        }

        if (/^[-*]\s+/.test(line)) {
            closeTable();
            if (!inList) { out.push('<ul class="list-disc list-inside space-y-0.5 my-1 text-sm">'); inList = true; }
            out.push(`<li>${inline(escHtml(line.replace(/^[-*]\s+/, '')))}</li>`);
            continue;
        }

        if (/^\d+\.\s+/.test(line)) {
            closeTable();
            if (!inList) { out.push('<ol class="list-decimal list-inside space-y-0.5 my-1 text-sm">'); inList = true; }
            out.push(`<li>${inline(escHtml(line.replace(/^\d+\.\s+/, '')))}</li>`);
            continue;
        }

        if (line.trim() === '') {
            closeList(); closeTable();
            out.push('<div class="h-1"></div>');
            continue;
        }

        closeList(); closeTable();
        out.push(`<p class="text-sm leading-relaxed">${inline(escHtml(line))}</p>`);
    }

    closeList();
    closeTable();
    return out.join('\n');
};

const messages     = ref(props.initialMessages || []);
const userInput    = ref('');
const isProcessing = ref(false);
const chatContainer = ref(null);
const sessionId    = ref(props.currentSessionId || null);

const selectedFile    = ref(null);
const selectedFileB64 = ref(null);
const fileInput       = ref(null);
const fileSent = computed(() => messages.value.some(m => m.isUser));

const sessionToDelete = ref(null);
const showDeleteModal = ref(false);

onMounted(async () => {
    if (!sessionId.value) {
        sessionId.value = generateSessionId();
        messages.value.push({
            id: Date.now(), text: props.agent.welcome_message,
            isUser: false, timestamp: new Date(),
        });
    } else {
        await scrollToBottom();
    }
});

const generateSessionId = () =>
    'imp_' + crypto.randomUUID().replace(/-/g, '').substring(0, 12);

const scrollToBottom = async () => {
    await nextTick();
    if (chatContainer.value)
        chatContainer.value.scrollTop = chatContainer.value.scrollHeight;
};

const isNewSession = () =>
    !props.currentSessionId && messages.value.filter(m => m.isUser).length === 0;

const formatTime = (ts) => {
    const d = ts instanceof Date ? ts : new Date(ts);
    return d.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' });
};

const ALLOWED_MIMES = [
    'application/pdf',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'text/csv',
];

const triggerFileInput = () => fileInput.value?.click();

const fileToBase64 = (file) => new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload  = () => resolve(reader.result.split(',')[1]);
    reader.onerror = () => reject(new Error('Error al leer fichero'));
    reader.readAsDataURL(file);
});

const handleFileChange = async (e) => {
    const file = e.target.files[0];
    if (!file) return;
    if (!ALLOWED_MIMES.includes(file.type)) {
        alert(trans('Only PDF, Excel or CSV files are accepted.'));
        return;
    }
    if (file.size > 10 * 1024 * 1024) {
        alert(trans('The file exceeds the maximum size of 10 MB.'));
        return;
    }
    selectedFile.value = file;
    try {
        selectedFileB64.value = await fileToBase64(file);
    } catch {
        alert(trans('Failed to read the file. Please try again.'));
        removeFile();
    }
};

const removeFile = () => {
    selectedFile.value    = null;
    selectedFileB64.value = null;
    if (fileInput.value) fileInput.value.value = '';
};

const canSend = () => {
    if (isProcessing.value) return false;
    if (fileSent.value) return !!userInput.value.trim();
    if (isNewSession()) return !!selectedFile.value;
    return !!userInput.value.trim() || !!selectedFile.value;
};

const sendMessage = async () => {
    if (!canSend()) return;

    const text    = userInput.value.trim();
    const fileObj = selectedFile.value;
    const fileB64 = selectedFileB64.value;

    messages.value.push({
        id: Date.now(),
        text: fileObj
            ? (text ? `📎 **${fileObj.name}**\n${text}` : `📎 **${fileObj.name}**`)
            : text,
        isUser: true, timestamp: new Date(),
    });

    userInput.value = '';
    removeFile();
    isProcessing.value = true;
    await scrollToBottom();

    try {
        const response = await axios.post(route('import.message'), {
            session_id: sessionId.value,
            message:    text || null,
            data:       fileB64 || null,
            file_name:  fileObj?.name || null,
            mime_type:  fileObj?.type || null,
        });

        const data = response.data;
        messages.value.push({
            id: Date.now() + 1,
            text: data.output ?? data.message ?? trans('No response received.'),
            isUser: false, timestamp: new Date(),
        });

        if (!props.currentSessionId) {
            router.visit(route('import.show', sessionId.value), {
                preserveState: true, preserveScroll: true, only: ['sessions'],
            });
        }
    } catch (error) {
        messages.value.push({
            id: Date.now() + 1,
            text: error.response?.data?.error
                ?? trans('Sorry, I encountered an error communicating with the server.'),
            isUser: false, timestamp: new Date(), isError: true,
        });
    } finally {
        isProcessing.value = false;
        await scrollToBottom();
    }
};

const createNewImport  = () => router.visit(route('import'));
const confirmDeletion  = (session) => { sessionToDelete.value = session; showDeleteModal.value = true; };
const deleteSession    = () => {
    if (!sessionToDelete.value) return;
    router.delete(route('import.destroy', sessionToDelete.value.session_id), {
        onSuccess: () => {
            if (sessionId.value === sessionToDelete.value.session_id) router.visit(route('import'));
            showDeleteModal.value = false;
            sessionToDelete.value = null;
        },
        preserveScroll: true, only: ['sessions'],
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

            <!--  -->
            <ImportSidebar
                :sessions="sessions"
                :current-session-id="sessionId"
                @new-import="createNewImport"
                @delete="confirmDeletion"
            />

            <div class="flex-1 flex flex-col overflow-hidden">

                <div class="flex items-center gap-4 px-8 py-4 border-b border-slate-200 dark:border-white/5 bg-white/30 dark:bg-transparent backdrop-blur-md shrink-0">
                    <div class="relative">
                        <img :alt="agent.description" :src="agent.avatar"
                            class="h-12 w-12 rounded-xl object-cover ring-2 ring-white/10">
                        <div class="absolute -bottom-1 -right-1 h-3.5 w-3.5 rounded-full bg-emerald-500 border-2 border-white dark:border-[#0f172a]"></div>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold leading-none text-slate-800 dark:text-slate-100">
                            {{ agent.name }}
                        </h3>
                        <p class="text-xs text-slate-500 font-medium mt-1">{{ agent.description }}</p>
                    </div>
                </div>

                <div class="flex-1 flex flex-col overflow-hidden">

                    <div v-if="messages.length === 0"
                        class="flex-1 flex items-center justify-center">
                        <div class="text-center text-gray-400 dark:text-gray-500 px-4">
                            <CloudUpload class="h-14 w-14 mx-auto mb-4 opacity-40" />
                            <p class="text-sm font-medium">
                                {{ $t('Start by uploading a document to process suppliers and materials.') }}
                            </p>
                            <p class="text-xs mt-1 opacity-60">
                                PDF · Excel (.xlsx / .xls) · CSV — máx. 10 MB
                            </p>
                        </div>
                    </div>

                    <div
                        v-else
                        ref="chatContainer"
                        class="flex-1 overflow-y-auto px-4 md:px-8 py-6 space-y-5 scroll-smooth"
                    >
                        <div
                            v-for="msg in messages"
                            :key="msg.id"
                            class="flex gap-3"
                            :class="msg.isUser ? 'justify-end' : 'justify-start'"
                        >
                            <!-- Avatar agente -->
                            <div v-if="!msg.isUser" class="shrink-0 pt-1">
                                <img :src="agent.avatar" :alt="agent.name"
                                    class="h-8 w-8 rounded-lg object-cover ring-1 ring-black/10 dark:ring-white/10">
                            </div>

                            <!-- Burbuja -->
                            <div
                                class="min-w-0 max-w-[85%] rounded-2xl px-4 py-3 text-sm shadow-sm"
                                :class="{
                                    'bg-indigo-600 text-white rounded-br-sm':
                                        msg.isUser,
                                    'bg-white dark:bg-white/5 border border-slate-200 dark:border-white/10 text-slate-800 dark:text-slate-100 rounded-bl-sm':
                                        !msg.isUser && !msg.isError,
                                    'bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800/40 text-red-700 dark:text-red-300 rounded-bl-sm':
                                        msg.isError,
                                }"
                            >
                                <!-- Badge error -->
                                <div v-if="msg.isError"
                                    class="flex items-center gap-1.5 mb-2 text-red-500 dark:text-red-400">
                                    <AlertCircle class="w-3.5 h-3.5 shrink-0" />
                                    <span class="text-[10px] font-bold uppercase tracking-wider">Error</span>
                                </div>

                                <div
                                    v-if="!msg.isUser"
                                    class="min-w-0 [&_strong]:font-semibold [&_em]:italic [&_del]:line-through [&_code]:font-mono [&_code]:text-indigo-500 dark:[&_code]:text-indigo-400 [&_code]:bg-slate-100 dark:[&_code]:bg-white/10 [&_code]:px-1 [&_code]:py-0.5 [&_code]:rounded [&_code]:text-[11px] [&_hr]:border-slate-200 dark:[&_hr]:border-white/10 [&_hr]:my-3 [&_table]:overflow-x-auto [&_table]:block [&_table]:max-w-full"
                                    v-html="renderMarkdown(msg.text)"
                                />

                                <p v-else class="whitespace-pre-wrap leading-relaxed">{{ msg.text }}</p>

                                <p class="mt-2 text-[10px] opacity-40 text-right select-none">
                                    {{ formatTime(msg.timestamp) }}
                                </p>
                            </div>
                        </div>

                        <div v-if="isProcessing" class="flex gap-3 justify-start">
                            <div class="shrink-0 pt-1">
                                <img :src="agent.avatar" :alt="agent.name"
                                    class="h-8 w-8 rounded-lg object-cover ring-1 ring-black/10 dark:ring-white/10">
                            </div>
                            <div class="bg-white dark:bg-white/5 border border-slate-200 dark:border-white/10 rounded-2xl rounded-bl-sm px-4 py-3 shadow-sm">
                                <div class="flex items-center gap-1">
                                    <span class="h-2 w-2 rounded-full bg-slate-300 dark:bg-slate-500 animate-bounce [animation-delay:-0.32s]"></span>
                                    <span class="h-2 w-2 rounded-full bg-slate-300 dark:bg-slate-500 animate-bounce [animation-delay:-0.16s]"></span>
                                    <span class="h-2 w-2 rounded-full bg-slate-300 dark:bg-slate-500 animate-bounce"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="px-4 md:px-8 pb-5 pt-3 border-t border-slate-200 dark:border-white/5 bg-white/30 dark:bg-transparent backdrop-blur-md shrink-0">

                        <div v-if="selectedFile" class="mb-2.5">
                            <span class="inline-flex items-center gap-2 px-3 py-1.5 bg-indigo-50 dark:bg-indigo-900/30 border border-indigo-200 dark:border-indigo-800/40 text-indigo-700 dark:text-indigo-300 rounded-lg text-xs">
                                <Paperclip class="w-3.5 h-3.5 shrink-0" />
                                <span class="font-medium truncate max-w-[200px]">{{ selectedFile.name }}</span>
                                <span class="opacity-50">({{ (selectedFile.size / 1024).toFixed(0) }} KB)</span>
                                <button type="button" @click="removeFile"
                                    class="ml-0.5 hover:text-red-500 transition-colors">
                                    <X class="w-3.5 h-3.5" />
                                </button>
                            </span>
                        </div>

                        <div class="relative">
                            <input type="file" ref="fileInput" class="hidden"
                                accept=".xlsx,.xls,.pdf,.csv" @change="handleFileChange">

                            <button v-if="!fileSent" type="button" @click="triggerFileInput" :disabled="isProcessing"
                                class="absolute left-3.5 top-1/2 -translate-y-1/2 flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:text-indigo-500 hover:bg-slate-100 dark:hover:bg-white/5 transition-colors disabled:opacity-40"
                                :title="$t('Attach document')">
                                <Paperclip class="w-4.5 h-4.5" />
                            </button>

                            <input
                                type="text"
                                v-model="userInput"
                                @keyup.enter="sendMessage"
                                :disabled="isProcessing"
                                :placeholder="isNewSession()
                                    ? $t('Upload a file or write an optional message...')
                                    : $t('Type your message here...')"
                                :class="fileSent ? 'pl-6' : 'pl-14'"
                                class="w-full h-14 pr-14 bg-slate-100 dark:bg-white/5 border border-slate-200 dark:border-white/10 rounded-2xl text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-400/60 transition-all disabled:opacity-60"
                            >

                            <button type="button" @click="sendMessage" :disabled="!canSend()"
                                class="absolute right-3 top-1/2 -translate-y-1/2 flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-600 text-white shadow hover:bg-indigo-700 hover:scale-105 active:scale-95 transition-all disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:scale-100 disabled:hover:bg-indigo-600">
                                <Loader2 v-if="isProcessing" class="animate-spin w-4 h-4" />
                                <Send v-else class="w-4 h-4" />
                            </button>
                        </div>

                        <p v-if="isNewSession() && !selectedFile && !fileSent"
                            class="mt-2 text-center text-xs text-slate-400 dark:text-slate-500">
                            Formatos aceptados: PDF · Excel (.xlsx / .xls) · CSV — máx. 10 MB
                        </p>
                    </div>
                </div>
            </div>
        </div>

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
