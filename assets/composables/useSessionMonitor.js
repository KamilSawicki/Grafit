import { onMounted, onUnmounted } from 'vue';
import { useSessionStore } from '@/stores/session';

const CHECK_INTERVAL = 60_000;
const EXPIRED_CHECK_INTERVAL = 5_000;

export function useSessionMonitor() {
    const session = useSessionStore();
    let timer = null;

    function schedule() {
        clearTimeout(timer);
        timer = setTimeout(run, session.isExpired ? EXPIRED_CHECK_INTERVAL : CHECK_INTERVAL);
    }

    async function run() {
        await session.check();
        schedule();
    }

    function onVisibilityChange() {
        if (document.visibilityState === 'visible') {
            run();
        }
    }

    onMounted(() => {
        schedule();
        document.addEventListener('visibilitychange', onVisibilityChange);
    });

    onUnmounted(() => {
        clearTimeout(timer);
        document.removeEventListener('visibilitychange', onVisibilityChange);
    });
}
