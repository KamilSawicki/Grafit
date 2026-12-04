import { ref } from 'vue';
import { defineStore } from 'pinia';
import api, { onUnauthorized } from '@/api/client';
import { useUserStore } from '@/stores/user';

export const useSessionStore = defineStore('session', () => {
    const userStore = useUserStore();
    const isExpired = ref(false);

    onUnauthorized(() => {
        isExpired.value = true;
    });

    async function check() {
        try {
            const { data } = await api.get('/me');

            if (String(data?.id) !== String(userStore.user.id)) {
                window.location.reload();

                return;
            }

            isExpired.value = false;
        } catch {
            // A 401 marks the session as expired through onUnauthorized; other errors are transient.
        }
    }

    return { isExpired, check };
});
