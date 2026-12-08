import { onMounted, onUnmounted } from 'vue';
import { useNoteStore } from '@/stores/note';

const SYNC_INTERVAL = 20_000;

export function useNotesSync() {
    const noteStore = useNoteStore();
    let timer = null;
    let running = false;

    async function sync() {
        if (running || document.visibilityState !== 'visible') {
            return;
        }

        running = true;
        await noteStore.sync().catch(() => {});
        running = false;
    }

    function onVisibilityChange() {
        if (document.visibilityState === 'visible') {
            sync();
        }
    }

    onMounted(() => {
        timer = setInterval(sync, SYNC_INTERVAL);
        document.addEventListener('visibilitychange', onVisibilityChange);
        window.addEventListener('focus', sync);
    });

    onUnmounted(() => {
        clearInterval(timer);
        document.removeEventListener('visibilitychange', onVisibilityChange);
        window.removeEventListener('focus', sync);
    });
}
