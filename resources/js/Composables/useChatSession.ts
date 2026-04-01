import { ref } from 'vue';

interface ChatSessionProps {
    initialSessionId?: string;
    conversationName?: string;
    agentToolName?: string;
    agentLabel?: string;
    initialMessages?: any[];  // Añadir esto
    [key: string]: any;
}

export function useChatSession(props: ChatSessionProps) {

    const sessionId = ref(props.initialSessionId || '');
    const currentConversationName = ref(props.conversationName);

    const conversationExists = ref(
        !!(props.initialSessionId && props.initialMessages && props.initialMessages.length > 0)
    );

    function makeMsgId(): string {
        return `msg_${Date.now()}_${Math.random().toString(36).substring(2, 9)}`;
    }

    function makeHexSessionId(): string {
        const bytes = new Uint8Array(16);
        crypto.getRandomValues(bytes);
        return Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
    }

    function updateUrl(newSession: string) {
        if (!props.agentLabel) return;

        const newPath = `/chat/${props.agentLabel}/${newSession}`;

        if (newPath !== window.location.pathname) {
            window.history.replaceState(null, '', newPath);
        }
    }

    function initializeSession() {
        if (!sessionId.value) {
            const newId = makeHexSessionId();
            sessionId.value = newId;
            if (props.agentLabel) {
                updateUrl(newId);
            }
        }
    }

    return {
        sessionId,
        currentConversationName,
        conversationExists,
        makeMsgId,
        makeHexSessionId,
        updateUrl,
        initializeSession
    };
}
