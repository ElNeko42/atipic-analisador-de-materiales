import { ref, onMounted, onBeforeUnmount } from 'vue';

export function useScrollBehavior() {
    const showScrollTop = ref(false);
    const scrollContainer = ref(null);
    const rootEl = ref(null);

    const onScroll = () => {
        const el = scrollContainer.value;
        if (el) showScrollTop.value = el.scrollTop > 300;
    };

    const scrollToTop = () => {
        const el = scrollContainer.value;
        if (el) el.scrollTo({ top: 0, behavior: 'smooth' });
    };

    const scrollToSection = (rIdx, type) => {
        const el = document.getElementById(`section-${rIdx}-${type}`);
        if (el && scrollContainer.value) {
            const containerTop = scrollContainer.value.getBoundingClientRect().top;
            const elTop = el.getBoundingClientRect().top;
            const offset = elTop - containerTop + scrollContainer.value.scrollTop;
            scrollContainer.value.scrollTo({ top: offset, behavior: 'smooth' });
        }
    };

    onMounted(() => {
        if (rootEl.value) {
            const parent = rootEl.value.closest('.overflow-y-auto') || rootEl.value.parentElement;
            if (parent) {
                scrollContainer.value = parent;
                parent.addEventListener('scroll', onScroll);
            }
        }
    });

    onBeforeUnmount(() => {
        if (scrollContainer.value) {
            scrollContainer.value.removeEventListener('scroll', onScroll);
        }
    });

    return {
        showScrollTop,
        scrollContainer,
        rootEl,
        scrollToTop,
        scrollToSection,
    };
}
