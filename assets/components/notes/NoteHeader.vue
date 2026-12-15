<script setup>
import { computed, ref } from 'vue';
import NoteExportButton from '@/components/notes/NoteExportButton.vue';
import ShareDialog from '@/components/notes/ShareDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PanelLeftIcon from '@/components/ui/icons/PanelLeftIcon.vue';
import PanelRightIcon from '@/components/ui/icons/PanelRightIcon.vue';
import { t } from '@/i18n';
import { useLayoutStore } from '@/stores/layout';
import { useNoteStore } from '@/stores/note';
import { AiAccess, useNotesStore } from '@/stores/notes';
import { noteKey } from '@/utils/noteKey';
import { displayTitle } from '@/utils/noteTitle';

const props = defineProps({
    note: {
        type: Object,
        required: true,
    },
});

const layout = useLayoutStore();
const notesStore = useNotesStore();
const noteStore = useNoteStore();

const isShareDialogOpen = ref(false);
const isKeyCopied = ref(false);
const key = computed(() => noteKey(props.note));
let copiedTimeout;

async function copyKey() {
    await navigator.clipboard.writeText(key.value);
    isKeyCopied.value = true;
    clearTimeout(copiedTimeout);
    copiedTimeout = setTimeout(() => (isKeyCopied.value = false), 1500);
}

const breadcrumb = computed(() =>
    [
        t('note.breadcrumb_root'),
        ...notesStore.ancestorsOf(props.note.id).map((ancestor) => displayTitle(ancestor.title)),
    ].join(' / '),
);
</script>

<template>
    <header class="note-header">
        <div class="note-header__meta">
            <button
                type="button"
                class="note-header__key"
                :title="$t(isKeyCopied ? 'note.key.copied' : 'note.key.copy')"
                @click="copyKey"
            >
                {{ isKeyCopied ? $t('note.key.copied') : key }}
            </button>
            <div class="note-header__breadcrumb">{{ breadcrumb }}</div>
        </div>
        <div class="note-header__row">
            <BaseButton
                v-if="!layout.isSidebarOpen"
                size="md"
                square
                :title="$t('home.show_sidebar')"
                :aria-label="$t('home.show_sidebar')"
                @click="layout.openSidebar()"
            >
                <PanelLeftIcon />
            </BaseButton>
            <input
                class="note-header__title"
                :value="note.title"
                :aria-label="$t('note.title_label')"
                :placeholder="$t('note.title.placeholder', {}, 'fields')"
                @input="notesStore.rename(note.id, $event.target.value)"
                @blur="noteStore.saveTitle()"
                @keydown.enter="$event.target.blur()"
            />
            <select
                class="note-header__ai-access"
                :value="note.aiAccess"
                :title="$t('note.ai_access')"
                :aria-label="$t('note.ai_access')"
                @change="notesStore.setAiAccess(note.id, $event.target.value)"
            >
                <option :value="AiAccess.FULL">{{ $t('note.ai.full') }}</option>
                <option :value="AiAccess.DENY">{{ $t('note.ai.deny') }}</option>
                <option :value="AiAccess.READ">{{ $t('note.ai.read') }}</option>
            </select>
            <BaseButton
                :variant="noteStore.isDirty ? 'primary' : 'outline'"
                size="md"
                :disabled="!noteStore.isDirty"
                :title="$t('note.save_shortcut')"
                @click="noteStore.save()"
            >
                {{ $t('note.save') }}
            </BaseButton>
            <BaseButton size="md" @click="isShareDialogOpen = true">{{ $t('share.button') }}</BaseButton>
            <NoteExportButton />
            <BaseButton
                v-if="!layout.isSidePanelOpen"
                size="md"
                square
                :title="$t('home.toggle_side_panel')"
                :aria-label="$t('home.toggle_side_panel')"
                @click="layout.openSidePanel()"
            >
                <PanelRightIcon />
            </BaseButton>
        </div>
        <ShareDialog v-if="isShareDialogOpen" @close="isShareDialogOpen = false" />
    </header>
</template>

<style lang="scss" scoped>
.note-header {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 14px 24px 12px;
    border-bottom: 1px solid var(--color-divider);

    &__meta {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    &__key {
        flex: none;
        padding: 1px 6px;
        border: 1px solid var(--color-border);
        border-radius: var(--radius-sm);
        background: var(--color-surface);
        color: var(--color-text-secondary);
        font-family: var(--font-mono);
        font-size: 12px;
        cursor: pointer;

        &:hover {
            border-color: var(--color-border-hover);
            color: var(--color-text);
        }
    }

    &__breadcrumb {
        overflow: hidden;
        color: var(--color-text-muted);
        font-family: var(--font-mono);
        font-size: 12px;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    &__row {
        display: flex;
        align-items: center;
        gap: 12px;
        min-height: 32px;
    }

    &__title {
        flex: 1;
        min-width: 120px;
        padding: 0;
        border: none;
        outline: none;
        background: transparent;
        color: var(--color-text);
        font-size: 22px;
        font-weight: 600;
        letter-spacing: -0.01em;
    }

    &__ai-access {
        height: 32px;
        padding: 0 8px;
        border: 1px solid var(--color-border);
        border-radius: var(--radius-sm);
        background: var(--color-surface);
        color: var(--color-text-control);
        font-size: 13px;
        cursor: pointer;

        &:hover {
            border-color: var(--color-border-hover);
        }
    }
}
</style>
