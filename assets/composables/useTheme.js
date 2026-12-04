import { ref } from 'vue';

export const THEMES = ['light', 'dark', 'system'];

const STORAGE_KEY = 'theme';

const theme = ref(document.documentElement.dataset.theme ?? 'system');

function setTheme(value) {
    theme.value = value;
    document.documentElement.dataset.theme = value;

    try {
        if (value === 'system') {
            localStorage.removeItem(STORAGE_KEY);
        } else {
            localStorage.setItem(STORAGE_KEY, value);
        }
    } catch {
        // The choice still applies until the page is reloaded.
    }
}

export function useTheme() {
    return { theme, setTheme };
}
