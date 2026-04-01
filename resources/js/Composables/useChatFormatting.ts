import { ref } from 'vue';
import type { Msg } from '@/Types/chat';
export function useChatFormatting() {
    const activeTypingInterval = ref<number | null>(null);

    function formatMessageContent(content: string): string {
        let html = content || '';
        html = html.replace(/\n\s*\n/g, '\n');
        html = html.replace(/\[\[(https?:\/\/[^\]]+)\]\]/g, '[$1]');

        const flexibleLinkRegex = /\*\*(.*?)(?:\*\*)?\[(https?:\/\/[^\]]+)\]/gi;
        html = html.replace(
            flexibleLinkRegex,
            '<a href="$2" class="text-[#0e76bc] hover:text-[#3e91c9] dark:text-blue-400 dark:hover:text-blue-300 transition-colors duration-200" target="_blank" rel="noopener noreferrer"><strong>$1</strong></a>'
        );

        html = html.replace(/---/g, '<hr class="my-1 border-gray-300 dark:border-gray-600" />');
        html = html.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');

        return html;
    }

    function displayMessageLineByLine(
        messageId: string,
        fullText: string,
        messages: Msg[],
        onScroll: () => void,
        onComplete?: () => void
    ) {
        if (activeTypingInterval.value) {
            clearInterval(activeTypingInterval.value);
            activeTypingInterval.value = null;
        }

        const messageIndex = messages.findIndex(msg => msg.id === messageId);
        if (messageIndex === -1 || messages[messageIndex].role !== 'assistant') {
            if (onComplete) onComplete();
            return;
        }

        const targetMessage = messages[messageIndex];
        targetMessage.content = fullText;
        targetMessage.displayLines = fullText.split('\n').filter(line => line.trim() !== '');
        targetMessage.animate = true;

        if (targetMessage.displayLines.length === 0) {
            targetMessage.animate = false;
            targetMessage.displayLines = [fullText];
            onScroll();
            if (onComplete) onComplete();
            return;
        }

        const linesToAnimate = [...targetMessage.displayLines];
        const lineDelay = 50;
        let currentAnimationLineIndex = 0;
        targetMessage.displayLines = [];

        const revealNextLine = () => {
            if (currentAnimationLineIndex < linesToAnimate.length) {
                targetMessage.displayLines.push(linesToAnimate[currentAnimationLineIndex]);
                currentAnimationLineIndex++;
                onScroll();
                activeTypingInterval.value = setTimeout(revealNextLine, lineDelay) as unknown as number;
            } else {
                setTimeout(() => {
                    if (activeTypingInterval.value) clearInterval(activeTypingInterval.value);
                    activeTypingInterval.value = null;
                    targetMessage.animate = false;
                    onScroll();
                    if (onComplete) onComplete();
                }, 300);
            }
        };

        revealNextLine();
    }

    return {
        activeTypingInterval,
        formatMessageContent,
        displayMessageLineByLine
    };
}
