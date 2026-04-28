<script setup>
import { ref, watch } from 'vue';
import { Send, Loader2, Paperclip, Image } from 'lucide-vue-next';

const model = defineModel({
    type: String,
    default: '',
});

defineProps({
    isProcessing: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['send']);

const textareaRef = ref(null);

const sendMessage = () => {
    if (!model.value.trim()) return;
    emit('send');
};

const handleKeydown = (event) => {
    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        sendMessage();
    }
};

const autoResize = () => {
    const el = textareaRef.value;
    if (!el) return;
    el.style.height = 'auto';
    el.style.height = Math.min(el.scrollHeight, 200) + 'px';
};

watch(model, (val) => {
    if (val === '') {
        const el = textareaRef.value;
        if (el) el.style.height = 'auto';
    }
});

defineExpose({ focus: () => textareaRef.value?.focus() });
</script>

<template>
    <div class="px-4 md:px-8 pb-4 pt-6 w-full">
        <div class="relative max-w-5xl mx-auto w-full bg-gray-100 dark:bg-white/5 border border-gray-200 dark:border-white/10 rounded-2xl overflow-hidden focus-within:ring-2 focus-within:ring-indigo-500/50 focus-within:border-indigo-500/50 transition-all">

            <!-- Textarea -->
            <textarea
                ref="textareaRef"
                v-model="model"
                @keydown="handleKeydown"
                @input="autoResize"
                rows="1"
                class="w-full min-h-[52px] max-h-[200px] bg-transparent border-0 border-none shadow-none outline-none ring-0 pl-4 pr-4 pt-[14px] pb-[50px] text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-0 focus:border-0 placeholder:text-gray-500 dark:placeholder:text-gray-400 resize-none overflow-y-auto leading-[1.5] text-sm"
                :placeholder="$t('Type your message here...')"
                :disabled="isProcessing"
            />

            <!-- Bottom Bar -->
            <div class="absolute bottom-0 left-0 right-0 flex items-center justify-between px-3 pb-3">
                <!-- Left Icons -->
                <div class="flex gap-1">
                    <button type="button" class="flex h-8 w-8 items-center justify-center rounded-lg hover:bg-gray-200 dark:hover:bg-white/10 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition-colors">
                        <Paperclip class="w-4 h-4" />
                    </button>
                    <button type="button" class="flex h-8 w-8 items-center justify-center rounded-lg hover:bg-gray-200 dark:hover:bg-white/10 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition-colors">
                        <Image class="w-4 h-4" />
                    </button>
                </div>

                <!-- Right: hint + send -->
                <div class="flex items-center gap-2">
                    <span class="text-[11px] text-gray-400 dark:text-gray-500 hidden sm:block select-none">
                        Shift + Enter para saltar línea
                    </span>
                    <button
                        type="button"
                        @click="sendMessage"
                        :disabled="isProcessing || !model.trim()"
                        class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#64748b] text-white shadow-md hover:bg-[#4f5f73] hover:scale-105 transition-all active:scale-95 group disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:scale-100 disabled:hover:bg-[#64748b]"
                    >
                        <span v-if="!isProcessing">
                            <Send class="w-4 h-4 group-hover:rotate-12 transition-transform" />
                        </span>
                        <span v-else>
                            <Loader2 class="animate-spin w-4 h-4" />
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
