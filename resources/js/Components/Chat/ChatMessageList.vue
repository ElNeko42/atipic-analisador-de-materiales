<script setup>
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';

const props = defineProps({
    messages: {
        type: Array,
        required: true,
    },
    isProcessing: {
        type: Boolean,
        default: false,
    },
    agent: {
        type: Object,
        required: true,
    },
});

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
    const date = new Date(timestamp);
    const today = new Date();
    const yesterday = new Date();
    yesterday.setDate(today.getDate() - 1);

    if (date.toLocaleDateString() === today.toLocaleDateString()) {
        return trans('Today');
    } else if (date.toLocaleDateString() === yesterday.toLocaleDateString()) {
        return trans('Yesterday');
    }

    return date.toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'long',
        year: date.getFullYear() !== today.getFullYear() ? 'numeric' : undefined
    });
};

</script>

<template>
    <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-8">
        <template v-for="(item, index) in groupedMessages" :key="item.id || index">
            <!-- Separador de Fecha Real -->
            <div v-if="item.type === 'date'" class="flex justify-center sticky top-0 z-10 py-2">
                <span class="px-4 py-1 rounded-full bg-slate-200 dark:bg-white/5 backdrop-blur-md text-[10px] font-bold uppercase tracking-widest text-slate-500 shadow-sm">
                    {{ $t(formatDateSeparator(item.value)) }}
                </span>
            </div>

            <div 
                v-else
                class="flex items-end gap-4 max-w-3xl"
                :class="item.isUser ? 'ml-auto flex-row-reverse' : ''"
            >
                <!-- Avatar -->
                <img 
                    v-if="item.isUser"
                    alt="User profile" 
                    class="h-9 w-9 rounded-full shrink-0 object-cover" 
                    :src="'https://ui-avatars.com/api/?name=' + $page.props.auth.user.name"
                >
                <img 
                    v-else
                    :alt="agent.name" 
                    class="h-9 w-9 rounded-full shrink-0 object-cover" 
                    :src="agent.avatar"
                >

                <div class="flex flex-col gap-1.5" :class="item.isUser ? 'items-end' : 'w-full'">
                    <!-- Nombre -->
                    <p 
                        class="text-[11px] font-bold text-slate-400"
                        :class="item.isUser ? 'mr-1 text-right' : 'ml-1'"
                    >
                        {{ item.isUser ? $t('User') : agent.name }}
                    </p>

                    <!-- Burbuja de Mensaje -->
                    <div 
                        class="p-4 rounded-2xl shadow-xl leading-relaxed transition-all duration-300"
                        :class="[
                            item.isUser 
                                ? 'bg-[#64748b]/20 text-slate-100 rounded-br-none' 
                                : item.isError 
                                    ? 'bg-red-500/20 text-red-200 rounded-bl-none border border-red-500/30'
                                    : 'glass-card text-slate-100 rounded-bl-none'
                        ]"
                    >
                        <!-- Contenido del Mensaje -->
                        <div class="text-sm" v-html="item.text"></div>
                    </div>

                    <!-- Timestamp -->
                    <p 
                        class="text-[10px] text-slate-500 mt-1"
                        :class="item.isUser ? 'self-end' : 'self-start'"
                    >
                        {{ new Date(item.timestamp).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}
                    </p>
                </div>
            </div>
        </template>
        
        <!-- Typing Indicator -->
        <div v-if="isProcessing" class="flex items-end gap-4 max-w-3xl">
            <img :alt="agent.name" class="h-9 w-9 rounded-full shrink-0 object-cover" :src="agent.avatar">
            <div class="flex flex-col gap-1.5">
                <p class="text-[11px] font-bold text-slate-400 ml-1">{{ agent.name }}</p>
                <div class="glass-card px-4 py-2 rounded-2xl rounded-bl-none animate-pulse">
                    <span class="text-slate-400 text-sm">...</span>
                </div>
            </div>
        </div>
    </div>
</template>
