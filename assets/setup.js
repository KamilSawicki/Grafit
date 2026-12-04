import { createApp } from 'vue';
import SetupApp from './SetupApp.vue';
import i18n from './i18n';
import './styles/fonts.js';
import './styles/main.scss';

createApp(SetupApp).use(i18n).mount('#app');
