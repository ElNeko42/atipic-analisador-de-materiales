import { ref, nextTick } from 'vue';

export function useChatScroll() {
    const scroller = ref<HTMLElement | null>(null);
    const userHasScrolled = ref(false);
    const isAutoScrolling = ref(false);
    let scrollTimeout: ReturnType<typeof setTimeout> | null = null;

    function isScrolledToBottom(): boolean {
        if (!scroller.value) return false;
        const tolerance = 20;
        return scroller.value.scrollHeight - scroller.value.scrollTop <= scroller.value.clientHeight + tolerance;
    }

    async function scrollToBottom(force = false) {
        if (userHasScrolled.value && !force) return;

        await nextTick();
        if (scroller.value) {
            isAutoScrolling.value = true;
            scroller.value.scrollTop = scroller.value.scrollHeight;

            setTimeout(() => {
                isAutoScrolling.value = false;
            }, 100);
        }
    }

    function handleUserScroll() {
        if (isAutoScrolling.value) return;

        userHasScrolled.value = true;

        if (scrollTimeout) {
            clearTimeout(scrollTimeout);
        }
        scrollTimeout = setTimeout(() => {
            if (isScrolledToBottom()) {
                userHasScrolled.value = false;
            }
        }, 100);
    }

    function resetUserScroll() {
        userHasScrolled.value = false;
        isAutoScrolling.value = false;
        if (scrollTimeout) {
            clearTimeout(scrollTimeout);
            scrollTimeout = null;
        }
    }

    function scrollToUserMessage(messageId: string, force = false) {
        if (userHasScrolled.value && !force) return;

        nextTick(() => {
            if (!scroller.value) return;
            const messageElement = scroller.value.querySelector(`[data-message-id="${messageId}"]`) as HTMLElement;

            if (messageElement) {
                isAutoScrolling.value = true;

                const paddingTop = 90;
                const targetScroll = Math.max(0, messageElement.offsetTop - paddingTop);

                scroller.value.scrollTo({
                    top: targetScroll,
                    behavior: 'smooth'
                });

                setTimeout(() => {
                    isAutoScrolling.value = false;
                }, 500);
            }
        });
    }


    function scrollDuringTyping() {
        if (userHasScrolled.value) return;

        if (scroller.value) {
            isAutoScrolling.value = true;
            scroller.value.scrollTop = scroller.value.scrollHeight;

            setTimeout(() => {
                isAutoScrolling.value = false;
            }, 50);
        }
    }

    /**
     *
     * @param userMessageId - ID del mensaje del usuario a mostrar
     * @param delay - Delay opcional para esperar renders adicionales
     */
    function scrollAfterResponse(userMessageId: string | null, delay = 50): Promise<void> {
        return new Promise((resolve) => {
            if (!userMessageId) {
                resolve();
                return;
            }

            nextTick(() => {
                setTimeout(() => {
                    scrollToUserMessage(userMessageId, true);
                    resolve();
                }, delay);
            });
        });
    }


    async function scrollOnSend() {
        resetUserScroll();
        await scrollToBottom(true);
    }

    return {
        scroller,
        userHasScrolled,
        isScrolledToBottom,
        scrollToBottom,
        scrollToUserMessage,
        handleUserScroll,
        resetUserScroll,
        scrollAfterResponse,
        scrollOnSend,
        scrollDuringTyping
    };
}
