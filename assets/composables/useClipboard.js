import { onUnmounted, ref } from 'vue';

export function useClipboard() {
    const copied = ref(null);
    let timer = null;

    async function copy(text, id = text) {
        await navigator.clipboard.writeText(text);
        copied.value = id;
        clearTimeout(timer);
        timer = setTimeout(() => (copied.value = null), 2000);
    }

    onUnmounted(() => clearTimeout(timer));

    return { copied, copy };
}
