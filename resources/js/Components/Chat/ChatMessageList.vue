<script setup>
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { RotateCcw, Download, Copy, Check } from 'lucide-vue-next';
import { useMarkdown } from '@/Composables/useMarkdown.js';

const props = defineProps({
    messages: {
        type:     Array,
        required: true,
    },
    loading: {
        type:    Boolean,
        default: false,
    },
    loadingMessageId: {
        type:    String,
        default: null,
    },
    agent: {
        type:     Object,
        required: true,
    },
    copiedMessageId: {
        type:    String,
        default: null,
    },
});

const emit = defineEmits(['retry', 'suggestion', 'scroll', 'copy']);

const { renderMarkdown } = useMarkdown();

const groupedMessages = computed(() => {
    const groups = [];
    let lastDate = null;

    props.messages.forEach((msg) => {
        const date = new Date(msg.timestamp).toLocaleDateString();
        if (date !== lastDate) {
            groups.push({ type: 'date', value: msg.timestamp });
            lastDate = date;
        }
        groups.push({ type: 'message', ...msg });
    });

    return groups;
});

const formatDateSeparator = (timestamp) => {
    const date      = new Date(timestamp);
    const today     = new Date();
    const yesterday = new Date();
    yesterday.setDate(today.getDate() - 1);

    if (date.toLocaleDateString() === today.toLocaleDateString())     return trans('Today');
    if (date.toLocaleDateString() === yesterday.toLocaleDateString()) return trans('Yesterday');

    return date.toLocaleDateString(undefined, {
        day:   'numeric',
        month: 'long',
        year:  date.getFullYear() !== today.getFullYear() ? 'numeric' : undefined,
    });
};

function extractTables(content) {
    if (!content) return [];
    const tableRegex = /(\|.+\|[\r\n]+\|[-| :]+\|[\r\n]+(?:\|.+\|[\r\n]*)+)/g;
    return [...content.matchAll(tableRegex)].map(m => m[0].trim());
}

function parseTableToRows(tableMarkdown) {
    const lines = tableMarkdown.split('\n').filter(l => l.trim());
    const rows = [];
    for (const line of lines) {
        if (/^\|[-| :]+\|$/.test(line.trim())) continue;
        const cells = line.split('|').map(c => c.trim()).filter((_, i, arr) => i > 0 && i < arr.length - 1);
        rows.push(cells);
    }
    return rows;
}

function exportTableAsCsv(tableMarkdown, index) {
    const rows = parseTableToRows(tableMarkdown);
    const csv  = rows.map(row =>
        row.map(cell => `"${cell.replace(/"/g, '""')}"`).join(',')
    ).join('\n');

    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url  = URL.createObjectURL(blob);
    const a    = document.createElement('a');
    a.href     = url;
    a.download = `tabla-${index + 1}.csv`;
    a.click();
    URL.revokeObjectURL(url);
}
</script>

<template>
    <div
        class="flex-1 overflow-y-auto custom-scrollbar px-6 py-4 space-y-6"
        @scroll="emit('scroll', $event)"
    >
        <template v-for="(item, index) in groupedMessages" :key="item.id || index">

            <!-- Separador de Fecha -->
            <div v-if="item.type === 'date'" class="flex justify-center sticky top-0 z-10 py-2">
                <span class="px-4 py-1 rounded-full bg-slate-100 dark:bg-white/5 backdrop-blur-md text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 shadow-sm">
                    {{ $t(formatDateSeparator(item.value)) }}
                </span>
            </div>

            <!-- ── Usuario ────────────────────────────────────────────────── -->
            <div v-else-if="item.role === 'user'" class="flex items-end justify-end gap-3">
                <div class="flex flex-col items-end gap-1 max-w-[70%]">
                    <div class="bg-[#00aeef]/10 dark:bg-[#64748b]/20 text-slate-800 dark:text-slate-100 px-4 py-3 rounded-2xl rounded-br-none shadow-sm text-sm leading-relaxed border border-[#00aeef]/20 dark:border-transparent whitespace-pre-wrap break-words">
                        {{ item.content }}
                    </div>
                    <p class="text-[10px] text-slate-400 mr-1">
                        {{ new Date(item.timestamp).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}
                    </p>
                </div>
                <img
                    alt="User profile"
                    class="h-8 w-8 rounded-full shrink-0 object-cover mb-5"
                    :src="'https://ui-avatars.com/api/?name=' + $page.props.auth.user.name + '&background=0284c7&color=fff'"
                >
            </div>

            <!-- ── Asistente ──────────────────────────────────────────────── -->
            <div
                v-else-if="item.role === 'assistant'"
                class="flex items-start gap-3 w-full"
                :data-message-id="item.id"
            >
                <img
                    :alt="agent.name"
                    class="h-8 w-8 rounded-full shrink-0 object-cover mt-1"
                    :src="agent.avatar"
                >

                <div class="flex flex-col gap-1 flex-1 min-w-0">
                    <p class="text-[11px] font-bold text-slate-500 dark:text-slate-400">{{ agent.name }}</p>

                    <!-- Loading dots -->
                    <div
                        v-if="loading && item.id === loadingMessageId && item.displayLines.length === 0"
                        class="flex items-center gap-1.5 py-2"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-slate-300 dark:bg-slate-400 animate-bounce [animation-delay:-0.3s]"></span>
                        <span class="h-1.5 w-1.5 rounded-full bg-slate-300 dark:bg-slate-400 animate-bounce [animation-delay:-0.15s]"></span>
                        <span class="h-1.5 w-1.5 rounded-full bg-slate-300 dark:bg-slate-400 animate-bounce"></span>
                    </div>

                    <!-- Error -->
                    <template v-else-if="item.error">
                        <p class="text-sm text-red-500 dark:text-red-300 leading-relaxed">{{ item.content }}</p>
                        <button
                            v-if="item.error.isRetryable"
                            @click="emit('retry')"
                            class="mt-1 flex items-center gap-1.5 text-xs text-red-400 hover:text-red-600 dark:hover:text-red-200 transition-colors"
                        >
                            <RotateCcw class="w-3 h-3" />
                            {{ $t('Retry') }}
                        </button>
                    </template>

                    <!-- Animación línea a línea -->
                    <div
                        v-else-if="item.animate && item.displayLines.length > 0"
                        class="text-sm text-slate-700 dark:text-slate-200 leading-relaxed"
                    >
                        <p
                            v-for="(line, i) in item.displayLines"
                            :key="`${item.id}-line-${i}`"
                            class="fade-in-line"
                            :style="{ animationDelay: `${i * 30}ms` }"
                            v-html="line || '&nbsp;'"
                        />
                    </div>

                    <!-- Markdown estático -->
                    <template v-else-if="item.content">
                        <div
                            class="prose-valerian text-sm leading-relaxed"
                            v-html="renderMarkdown(item.content)"
                        />

                        <div class="flex flex-wrap items-center gap-1 mt-1">
                            <button
                                @click="emit('copy', item)"
                                class="inline-flex items-center gap-1.5 text-xs text-slate-400 dark:text-slate-500 hover:text-slate-600 dark:hover:text-slate-300 transition-colors px-2 py-1 rounded-md hover:bg-slate-100 dark:hover:bg-white/5"
                            >
                                <Check v-if="copiedMessageId === item.id" class="w-3.5 h-3.5 text-emerald-500" />
                                <Copy v-else class="w-3.5 h-3.5" />
                                <span>{{ copiedMessageId === item.id ? $t('Copied') : $t('Copy') }}</span>
                            </button>

                            <button
                                v-for="(table, tIdx) in extractTables(item.content)"
                                :key="`table-export-${item.id}-${tIdx}`"
                                @click="exportTableAsCsv(table, tIdx)"
                                class="inline-flex items-center gap-1.5 text-xs text-slate-400 hover:text-[#00aeef] dark:hover:text-[#00aeef] transition-colors px-2 py-1 rounded-md hover:bg-slate-100 dark:hover:bg-white/5"
                            >
                                <Download class="w-3.5 h-3.5" />
                                {{ $t('Export table') }}{{ extractTables(item.content).length > 1 ? ` ${tIdx + 1}` : '' }}
                            </button>
                        </div>
                    </template>

                    <!-- Suggestions -->
                    <div
                        v-if="!item.animate && !item.error && item.metadata?.suggestions?.length"
                        class="flex flex-wrap gap-2 mt-2"
                    >
                        <button
                            v-for="s in item.metadata.suggestions"
                            :key="s.label"
                            @click="emit('suggestion', s.query)"
                            class="text-xs px-3 py-1.5 rounded-full border border-slate-300 dark:border-slate-600/60 text-slate-600 dark:text-slate-400 hover:border-[#00aeef] hover:text-[#00aeef] hover:bg-[#00aeef]/5 transition-all"
                        >
                            {{ s.label }}
                        </button>
                    </div>

                    <p v-if="item.content || item.error" class="text-[10px] text-slate-400 mt-0.5">
                        {{ new Date(item.timestamp).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}
                    </p>
                </div>
            </div>

        </template>
    </div>
</template>

<style scoped>
.fade-in-line {
    opacity: 0;
    animation: fadeInLine 0.4s ease-out forwards;
    margin-bottom: 0.1rem;
    line-height: 1.6;
}
.fade-in-line:last-child { margin-bottom: 0; }

@keyframes fadeInLine {
    from { opacity: 0; transform: translateY(6px); }
    to   { opacity: 1; transform: translateY(0); }
}
</style>
