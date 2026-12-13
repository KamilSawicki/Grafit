<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import AppSidebar from '@/components/layout/AppSidebar.vue';
import PanelResizer from '@/components/layout/PanelResizer.vue';
import SidePanel from '@/components/layout/SidePanel.vue';
import NoteChatPanel from '@/components/notes/panel/NoteChatPanel.vue';
import NoteCssPanel from '@/components/notes/panel/NoteCssPanel.vue';
import NoteVersionsPanel from '@/components/notes/panel/NoteVersionsPanel.vue';
import RelatedNotesPanel from '@/components/notes/panel/RelatedNotesPanel.vue';
import { useNotesSync } from '@/composables/useNotesSync';
import { useAssistantStore } from '@/stores/assistant';
import { SIDE_PANEL_WIDTH, SIDEBAR_WIDTH, useLayoutStore } from '@/stores/layout';
import { useNoteStore } from '@/stores/note';
import { AiAccess, useNotesStore } from '@/stores/notes';
import { t } from '@/i18n';

const layout = useLayoutStore();
const noteStore = useNoteStore();
const notesStore = useNotesStore();
const assistant = useAssistantStore();

const isChatAvailable = computed(
    () =>
        assistant.isAvailable &&
        noteStore.note !== null &&
        notesStore.find(noteStore.note.id)?.aiAccess !== AiAccess.DENY,
);

const sidePanelTabs = computed(() => [
    { key: 'related', label: t('side_panel.tabs.related') },
    { key: 'css', label: t('side_panel.tabs.css') },
    { key: 'versions', label: t('side_panel.tabs.versions') },
    ...(isChatAvailable.value ? [{ key: 'chat', label: t('side_panel.tabs.chat') }] : []),
]);
const activeSidePanelTab = ref('related');

watch(sidePanelTabs, (tabs) => {
    if (!tabs.some((tab) => tab.key === activeSidePanelTab.value)) {
        activeSidePanelTab.value = 'related';
    }
});

onMounted(() => assistant.loadKeys().catch(() => {}));

useNotesSync();
</script>

<template>
    <div
        class="notes-layout"
        :style="{ '--sidebar-width': `${layout.sidebarWidth}px`, '--side-panel-width': `${layout.sidePanelWidth}px` }"
    >
        <div v-show="layout.isSidebarOpen" class="notes-layout__sidebar">
            <AppSidebar />
            <PanelResizer
                v-model="layout.sidebarWidth"
                edge="right"
                :min="SIDEBAR_WIDTH.min"
                :max="SIDEBAR_WIDTH.max"
                :default-width="SIDEBAR_WIDTH.default"
                :label="$t('sidebar.resize')"
            />
        </div>

        <main class="notes-layout__main">
            <RouterView />
        </main>

        <SidePanel
            v-if="layout.isSidePanelOpen"
            v-model="activeSidePanelTab"
            :tabs="sidePanelTabs"
            :overlay="layout.isSidePanelOverlay"
            @close="layout.closeSidePanel()"
        >
            <template #resizer>
                <PanelResizer
                    v-model="layout.sidePanelWidth"
                    edge="left"
                    :min="SIDE_PANEL_WIDTH.min"
                    :max="SIDE_PANEL_WIDTH.max"
                    :default-width="SIDE_PANEL_WIDTH.default"
                    :label="$t('side_panel.resize')"
                />
            </template>
            <template #related>
                <RelatedNotesPanel v-if="noteStore.note" />
                <p v-else class="notes-layout__panel-empty">{{ $t('side_panel.empty.related') }}</p>
            </template>
            <template #css>
                <NoteCssPanel v-if="noteStore.note" />
                <p v-else class="notes-layout__panel-empty">{{ $t('side_panel.empty.css') }}</p>
            </template>
            <template #versions>
                <NoteVersionsPanel v-if="noteStore.note" />
                <p v-else class="notes-layout__panel-empty">{{ $t('side_panel.empty.versions') }}</p>
            </template>
            <template #chat>
                <NoteChatPanel v-if="isChatAvailable" />
            </template>
        </SidePanel>
    </div>
</template>

<style lang="scss" scoped>
.notes-layout {
    position: relative;
    display: flex;
    height: 100vh;
    overflow: hidden;

    &__sidebar {
        position: relative;
        display: flex;
        flex: none;
    }

    &__main {
        display: flex;
        flex: 1;
        flex-direction: column;
        min-width: 0;
        background: var(--color-surface);
    }

    &__panel-empty {
        margin: 0;
        color: var(--color-text-muted);
        font-size: 12.5px;
        line-height: 1.5;
    }
}
</style>
