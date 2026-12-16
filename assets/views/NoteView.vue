<script setup>
import { computed, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import ImageUploadDialog from '@/components/notes/ImageUploadDialog.vue';
import NoteEditor from '@/components/notes/NoteEditor.vue';
import NoteFooter from '@/components/notes/NoteFooter.vue';
import NoteHeader from '@/components/notes/NoteHeader.vue';
import NotePreview from '@/components/notes/NotePreview.vue';
import NoteToolbar from '@/components/notes/NoteToolbar.vue';
import RemoteChangeBanner from '@/components/notes/RemoteChangeBanner.vue';
import TodoEditor from '@/components/notes/TodoEditor.vue';
import VersionBanner from '@/components/notes/VersionBanner.vue';
import SegmentedControl from '@/components/ui/SegmentedControl.vue';
import { useDocumentTitle } from '@/composables/useDocumentTitle';
import { useScrollSync } from '@/composables/useScrollSync';
import { t } from '@/i18n';
import { useNoteStore } from '@/stores/note';
import { NoteType, useNotesStore } from '@/stores/notes';

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
});

const notesStore = useNotesStore();
const noteStore = useNoteStore();

const viewModes = [
    { value: 'edit', label: t('note.mode.edit') },
    { value: 'split', label: t('note.mode.split') },
    { value: 'preview', label: t('note.mode.preview') },
];
const viewMode = ref('split');
const editor = useTemplateRef('editor');
const preview = useTemplateRef('preview');

const summary = computed(() => notesStore.find(props.id));
const viewedVersion = computed(() => noteStore.viewedVersion);
const showEditor = computed(() => viewMode.value !== 'preview' && !viewedVersion.value);
const showPreview = computed(() => viewMode.value !== 'edit' || viewedVersion.value !== null);
const isTodo = computed(() => summary.value?.type === NoteType.TODO);

watch(
    isTodo,
    (todo, wasTodo) => {
        if (todo) {
            viewMode.value = 'preview';
        } else if (wasTodo) {
            viewMode.value = 'split';
        }
    },
    { immediate: true },
);

useDocumentTitle(() => summary.value?.title);
useScrollSync(editor, preview, () => noteStore.note?.content);

watch(
    () => props.id,
    async (id) => {
        notesStore.select(id);

        if (notesStore.find(id)) {
            await noteStore.load(id);
        }
    },
    { immediate: true },
);

const isImageDialogOpen = ref(false);

function onCommand(command) {
    if (command === 'image') {
        isImageDialogOpen.value = true;
    } else {
        editor.value?.run(command);
    }
}

function insertImages(files) {
    isImageDialogOpen.value = false;
    editor.value?.insertImages(files);
}

function onKeydown(event) {
    if ((event.ctrlKey || event.metaKey) && !event.shiftKey && !event.altKey && event.key.toLowerCase() === 's') {
        event.preventDefault();

        if (noteStore.isDirty) {
            noteStore.save();
        }
    }
}

onMounted(() => window.addEventListener('keydown', onKeydown));

onUnmounted(() => {
    window.removeEventListener('keydown', onKeydown);
    notesStore.select(null);
    noteStore.flushAutosave().finally(() => noteStore.clear());
});
</script>

<template>
    <div v-if="summary && noteStore.note" class="note-view">
        <NoteHeader :note="summary" />

        <NoteToolbar :disabled="!showEditor" @command="onCommand">
            <template #end>
                <SegmentedControl v-model="viewMode" :options="viewModes" />
            </template>
        </NoteToolbar>

        <RemoteChangeBanner v-if="noteStore.remoteChange" />
        <VersionBanner v-if="viewedVersion" />

        <div class="note-view__panes">
            <NoteEditor v-if="showEditor" ref="editor" />
            <TodoEditor
                v-if="showPreview && isTodo && !viewedVersion"
                ref="preview"
                :class="{ 'note-view__preview--split': showEditor }"
            />
            <NotePreview
                v-else-if="showPreview"
                ref="preview"
                :content="viewedVersion?.content ?? noteStore.note.content"
                :interactive="!viewedVersion"
                :class="{ 'note-view__preview--split': showEditor }"
            />
        </div>

        <NoteFooter :note="summary" />

        <ImageUploadDialog v-if="isImageDialogOpen" @insert="insertImages" @close="isImageDialogOpen = false" />
    </div>

    <p v-else-if="!summary" class="note-view__missing">{{ $t('note.not_found') }}</p>
</template>

<style lang="scss" scoped>
.note-view {
    display: flex;
    flex: 1;
    flex-direction: column;
    min-height: 0;

    &__panes {
        display: flex;
        flex: 1;
        min-height: 0;
    }

    &__preview--split {
        border-left: 1px solid var(--color-divider);
    }

    &__missing {
        margin: auto;
        color: var(--color-text-muted);
    }
}
</style>
