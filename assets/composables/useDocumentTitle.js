import { onUnmounted, watchEffect } from 'vue';

const APP_NAME = 'NotingApp';

export function useDocumentTitle(title) {
    watchEffect(() => {
        const value = title()?.trim();
        document.title = value ? `${value} · ${APP_NAME}` : APP_NAME;
    });

    onUnmounted(() => {
        document.title = APP_NAME;
    });
}
