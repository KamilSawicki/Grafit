import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import router from './router';
import i18n from './i18n';
import './styles/fonts.js';
import './styles/main.scss';
import { useNotesStore } from './stores/notes';
import { useStylesStore } from './stores/styles';
import { useUserStore } from './stores/user';
import UnavailableView from './views/UnavailableView.vue';

async function start() {
    const pinia = createPinia();

    try {
        await useUserStore(pinia).load();
        await useNotesStore(pinia).load();
        await useStylesStore(pinia).loadUserCss();
    } catch (error) {
        console.error(error);
        createApp(UnavailableView).use(i18n).mount('#app');

        return;
    }

    createApp(App).use(pinia).use(router).use(i18n).mount('#app');
}

start();
