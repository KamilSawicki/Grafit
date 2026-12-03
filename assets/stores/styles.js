import { ref } from 'vue';
import { defineStore } from 'pinia';
import api from '@/api/client';

export const useStylesStore = defineStore('styles', () => {
    const appCss = ref('');
    const userCss = ref('');

    async function load() {
        const [system, user] = await Promise.all([api.get('/system-css'), api.get('/user-css')]);

        appCss.value = system.data.css;
        userCss.value = user.data.css;
    }

    async function updateAppCss(css) {
        await api.put('/system-css', { css });
        appCss.value = css;
    }

    async function updateUserCss(css) {
        await api.put('/user-css', { css });
        userCss.value = css;
    }

    return { appCss, userCss, load, updateAppCss, updateUserCss };
});
