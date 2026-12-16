<script setup>
import { computed, onUnmounted, ref, useTemplateRef, watchEffect, watchPostEffect } from 'vue';
import { useNoteLinks } from '@/composables/useNoteLinks';
import { useTheme } from '@/composables/useTheme';
import { renderMarkdown } from '@/markdown';
import { renderDiagrams } from '@/markdown/diagrams';
import { useNoteStore } from '@/stores/note';
import { NoteType, useNotesStore } from '@/stores/notes';
import { useStylesStore } from '@/stores/styles';
import { taskKey as taskKeyOf } from '@/utils/noteKey';
import { scopeCss } from '@/utils/scopeCss';

const props = defineProps({
    content: {
        type: String,
        required: true,
    },
    interactive: {
        type: Boolean,
        default: false,
    },
});

const noteStore = useNoteStore();
const notesStore = useNotesStore();
const stylesStore = useStylesStore();

const element = useTemplateRef('element');
const html = computed(() =>
    renderMarkdown(props.content, { noteLink, taskKey, interactiveTasks: props.interactive, sourceLines: true }),
);

const { theme } = useTheme();
const darkScheme = window.matchMedia('(prefers-color-scheme: dark)');
const systemDark = ref(darkScheme.matches);
const updateSystemDark = (event) => (systemDark.value = event.matches);
darkScheme.addEventListener('change', updateSystemDark);
const dark = computed(() => theme.value === 'dark' || (theme.value === 'system' && systemDark.value));

watchPostEffect(() => {
    html.value;
    renderDiagrams(element.value, { dark: dark.value });
});

const { noteLink, openNoteLink } = useNoteLinks();

function taskKey(number) {
    const note = notesStore.find(noteStore.note?.id);

    return note?.type === NoteType.TODO ? taskKeyOf(note, number) : null;
}

function onChange(event) {
    const checkbox = event.target.closest('input.task-checkbox');

    if (checkbox && props.interactive) {
        noteStore.toggleTask(Number(checkbox.dataset.taskLine));
    }
}

const previewId = crypto.randomUUID();
const scope = `.note-preview[data-preview="${previewId}"]`;
const sheet = new CSSStyleSheet();
document.adoptedStyleSheets = [...document.adoptedStyleSheets, sheet];

watchEffect(() => {
    sheet.replaceSync(
        [stylesStore.appCss, stylesStore.userCss, noteStore.note?.css ?? '']
            .map((css) => scopeCss(css, scope))
            .join('\n'),
    );
});

defineExpose({ element });

onUnmounted(() => {
    darkScheme.removeEventListener('change', updateSystemDark);
    document.adoptedStyleSheets = document.adoptedStyleSheets.filter((adopted) => adopted !== sheet);
});
</script>

<template>
    <div ref="element" class="note-preview" :data-preview="previewId">
        <!-- eslint-disable-next-line vue/no-v-html -- markdown-it escapes HTML in the content (html: false). -->
        <article class="note" @click="openNoteLink" @change="onChange" v-html="html" />
    </div>
</template>

<style lang="scss" scoped>
.note-preview {
    flex: 1;
    min-width: 0;
    overflow: auto;

    .note {
        max-width: 740px;
        margin: 0 auto;
        padding: 32px 40px;
    }

    :deep(img) {
        max-width: 100%;
        height: auto;
    }

    :deep(.note-hidden) {
        padding: 0 3px;
        border-radius: 3px;
        background: var(--color-hidden-bg);
        box-decoration-break: clone;
    }
}
</style>
