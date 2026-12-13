import { ref, watch } from 'vue';
import { defineStore } from 'pinia';
import { useMediaQuery } from '@/composables/useMediaQuery';

const PANEL_OVERLAY_WIDTH = 1200;
const WIDTHS_STORAGE_KEY = 'panel-widths';

export const SIDEBAR_WIDTH = Object.freeze({ min: 200, max: 480, default: 268 });
export const SIDE_PANEL_WIDTH = Object.freeze({ min: 280, max: 720, default: 320 });

function storedWidths() {
    try {
        return JSON.parse(localStorage.getItem(WIDTHS_STORAGE_KEY)) ?? {};
    } catch {
        return {};
    }
}

function validWidth(value, limits) {
    return Number.isFinite(value) ? Math.min(limits.max, Math.max(limits.min, value)) : limits.default;
}

export const useLayoutStore = defineStore('layout', () => {
    const isSidePanelOverlay = useMediaQuery(`(max-width: ${PANEL_OVERLAY_WIDTH - 1}px)`);
    const isSidePanelOpen = ref(!isSidePanelOverlay.value);
    const isSidebarOpen = ref(true);
    const stored = storedWidths();
    const sidebarWidth = ref(validWidth(stored.sidebar, SIDEBAR_WIDTH));
    const sidePanelWidth = ref(validWidth(stored.sidePanel, SIDE_PANEL_WIDTH));

    watch([sidebarWidth, sidePanelWidth], ([sidebar, sidePanel]) => {
        try {
            localStorage.setItem(WIDTHS_STORAGE_KEY, JSON.stringify({ sidebar, sidePanel }));
        } catch {
            // The widths still apply until the page is reloaded.
        }
    });

    function openSidePanel() {
        isSidePanelOpen.value = true;
    }

    function closeSidePanel() {
        isSidePanelOpen.value = false;
    }

    function openSidebar() {
        isSidebarOpen.value = true;
    }

    function closeSidebar() {
        isSidebarOpen.value = false;
    }

    return {
        isSidePanelOverlay,
        isSidePanelOpen,
        isSidebarOpen,
        sidebarWidth,
        sidePanelWidth,
        openSidePanel,
        closeSidePanel,
        openSidebar,
        closeSidebar,
    };
});
