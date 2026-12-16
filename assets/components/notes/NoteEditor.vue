<script setup>
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import NoteContextToolbar from '@/components/notes/NoteContextToolbar.vue';
import CodeEditor from '@/components/ui/CodeEditor.vue';
import { COMMANDS, continueList, indent, outdent } from '@/editor/commands';
import { contextAction, contextToolbar } from '@/editor/contextActions';
import { imageError, imageMarkdown, uploadErrorMessage } from '@/editor/images';
import { mapPosition } from '@/editor/tasks';
import { t } from '@/i18n';
import { useNoteStore } from '@/stores/note';

const SHORTCUTS = { b: 'bold', i: 'italic' };

const noteStore = useNoteStore();
const editor = useTemplateRef('editor');
const textarea = computed(() => editor.value?.element);
const isDragging = ref(false);
const error = ref(null);
let uploadCounter = 0;
let tabMovesFocus = false;
const toolbar = ref(null);

function refreshToolbar() {
    toolbar.value = textarea.value ? contextToolbar(currentState()) : null;
}

function runContextAction(action) {
    const state = currentState();
    const current = contextToolbar(state);
    const change = current && contextAction(state, current.context, action);

    if (change) {
        apply(change);
    }
}

watch(
    () => noteStore.note?.id,
    () => (toolbar.value = null),
);

watch(
    () => noteStore.note?.content,
    async (content) => {
        const element = textarea.value;

        if (!element || document.activeElement !== element || content === undefined || element.value === content) {
            return;
        }

        const before = element.value;
        const [start, end] = [element.selectionStart, element.selectionEnd].map((position) =>
            mapPosition(before, content, position),
        );

        await nextTick();
        element.setSelectionRange(start, end);
    },
);

async function apply(change) {
    const element = textarea.value;

    element.focus();
    element.setSelectionRange(change.from, change.to);

    if (!document.execCommand('insertText', false, change.insert)) {
        element.setRangeText(change.insert, change.from, change.to, 'end');
        noteStore.updateContent(element.value);
    }

    await nextTick();
    element.setSelectionRange(change.selectionStart, change.selectionEnd ?? change.selectionStart);
    refreshToolbar();
}

function currentState() {
    const { value, selectionStart, selectionEnd } = textarea.value;

    return { text: value, start: selectionStart, end: selectionEnd };
}

function run(command) {
    apply(COMMANDS[command](currentState()));
}

function shift(position, from, removed, inserted) {
    if (position <= from) {
        return position;
    }

    return position >= from + removed ? position - removed + inserted : from + inserted;
}

async function replacePlaceholder(placeholder, replacement) {
    const content = noteStore.note?.content ?? '';
    const from = content.indexOf(placeholder);

    if (from === -1) {
        return;
    }

    const element = textarea.value;
    const selection = element && [element.selectionStart, element.selectionEnd];

    noteStore.updateContent(content.slice(0, from) + replacement + content.slice(from + placeholder.length));

    if (selection && document.activeElement === element) {
        await nextTick();
        const [start, end] = selection.map((position) => shift(position, from, placeholder.length, replacement.length));
        element.setSelectionRange(start, end);
    }
}

async function insertImages(files) {
    const images = [...files];
    const errors = images.map(imageError);
    const valid = images.filter((_, index) => errors[index] === null);

    error.value = errors.find((message) => message !== null) ?? null;

    if (valid.length === 0) {
        return;
    }

    const placeholders = valid.map(
        (file) => `[${t('editor.image.uploading', { name: file.name })} #${++uploadCounter}]`,
    );
    const insert = placeholders.join('\n\n');
    const { start, end } = currentState();
    await apply({ from: start, to: end, insert, selectionStart: start + insert.length });

    await Promise.all(
        valid.map(async (file, index) => {
            let replacement = '';

            try {
                const attachment = await noteStore.uploadAttachment(file);
                replacement = imageMarkdown(file.name, attachment.url);
            } catch (uploadError) {
                error.value = uploadErrorMessage(uploadError, file);
            }

            await replacePlaceholder(placeholders[index], replacement);
        }),
    );
}

function hasFiles(event) {
    return [...(event.dataTransfer?.types ?? [])].includes('Files');
}

function onDragOver(event) {
    if (hasFiles(event)) {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'copy';
        isDragging.value = true;
    }
}

function onDrop(event) {
    isDragging.value = false;

    if (hasFiles(event)) {
        event.preventDefault();
        insertImages(event.dataTransfer.files);
    }
}

function onPaste(event) {
    const files = [...(event.clipboardData?.files ?? [])].filter((file) => file.type.startsWith('image/'));

    if (files.length > 0) {
        event.preventDefault();
        insertImages(files);
    }
}

function onKeydown(event) {
    const modifier = event.ctrlKey || event.metaKey;
    const shortcut = SHORTCUTS[event.key.toLowerCase()];
    const escaped = tabMovesFocus;
    tabMovesFocus = event.key === 'Escape';

    if (event.key === 'Tab' && !modifier && !event.altKey && !escaped) {
        event.preventDefault();
        apply((event.shiftKey ? outdent : indent)(currentState()));
    } else if (modifier && event.shiftKey && !event.altKey && event.key.toLowerCase() === 'h') {
        event.preventDefault();
        run('hidden');
    } else if (modifier && !event.shiftKey && !event.altKey && shortcut) {
        event.preventDefault();
        run(shortcut);
    } else if (event.key === 'Enter' && !modifier && !event.shiftKey) {
        const change = continueList(currentState());

        if (change) {
            event.preventDefault();
            apply(change);
        }
    }
}

defineExpose({
    run,
    insertImages,
    scrollElement: () => editor.value?.element,
    lineTops: () => editor.value?.lineTops() ?? new Map(),
});
</script>

<template>
    <div class="note-editor" :class="{ 'note-editor--dragging': isDragging }">
        <p v-if="error" class="note-editor__error" role="alert">
            <span>{{ error }}</span>
            <button
                type="button"
                class="note-editor__error-close"
                :title="$t('editor.image.errors.close')"
                :aria-label="$t('editor.image.errors.close')"
                @click="error = null"
            >
                ×
            </button>
        </p>
        <NoteContextToolbar v-if="toolbar" :toolbar="toolbar" @action="runContextAction" />
        <CodeEditor
            ref="editor"
            class="note-editor__input"
            language="markdown"
            :value="noteStore.note.content"
            :aria-label="$t('note.editor_label')"
            @input="
                noteStore.updateContent($event.target.value);
                refreshToolbar();
            "
            @keydown="onKeydown"
            @keyup="refreshToolbar"
            @mouseup="refreshToolbar"
            @focus="refreshToolbar"
            @select="refreshToolbar"
            @paste="onPaste"
            @dragover="onDragOver"
            @dragleave="isDragging = false"
            @drop="onDrop"
        />
    </div>
</template>

<style lang="scss" scoped>
.note-editor {
    display: flex;
    flex: 1;
    flex-direction: column;
    min-width: 0;
    min-height: 0;
    background: var(--color-editor-bg);

    &--dragging {
        outline: 2px dashed var(--color-accent);
        outline-offset: -6px;
        background: var(--color-accent-drop);
    }

    &__input {
        flex: 1;
        min-height: 0;
        color: var(--color-text);
        font-family: var(--font-mono);
        font-size: 13.5px;
        line-height: 1.7;
        tab-size: 4;
        --code-editor-padding: 24px 28px;
    }

    &__error {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin: 0;
        padding: 8px 12px 8px 28px;
        background: var(--color-danger-bg);
        color: var(--color-danger);
        font-size: 12.5px;
    }

    &__error-close {
        padding: 0 4px;
        border: none;
        background: transparent;
        color: inherit;
        font-size: 15px;
        line-height: 1;
        cursor: pointer;
    }
}
</style>
