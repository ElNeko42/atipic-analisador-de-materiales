<script setup>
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

const sendMessage = () => {
    if (!model.value.trim() || false) return;
    emit('send');
};
</script>

<template>
    <div class="px-4 md:px-8 pb-4 pt-6 w-full">
        <div class="relative max-w-5xl mx-auto w-full">
            <!-- Left Icons -->
            <div class="absolute left-4 top-1/2 -translate-y-1/2 flex gap-2">
                <button type="button" class="flex h-8 w-8 items-center justify-center rounded-lg hover:bg-gray-200 dark:hover:bg-white/5 text-gray-500 transition-colors">
                    <Paperclip class="w-5 h-5" />
                </button>
                <button type="button" class="flex h-8 w-8 items-center justify-center rounded-lg hover:bg-gray-200 dark:hover:bg-white/5 text-gray-500 transition-colors">
                    <Image class="w-5 h-5" />
                </button>
            </div>

            <!-- Input -->
            <input 
                type="text" 
                v-model="model"
                @keyup.enter="sendMessage"
                class="w-full h-16 bg-gray-100 dark:bg-white/5 border border-gray-200 dark:border-white/10 rounded-2xl pl-24 pr-20 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/50 focus:border-indigo-500/50 transition-all placeholder:text-gray-500 dark:placeholder:text-gray-400"
                :placeholder="$t('Type your message here...')"
                :disabled="isProcessing"
            >

            <!-- Right Action (Send) -->
            <div class="absolute right-3 top-1/2 -translate-y-1/2 flex items-center gap-2">
                <button 
                    type="button"
                    @click="sendMessage"
                    :disabled="isProcessing || !model.trim()"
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
</template>
