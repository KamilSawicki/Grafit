import { computed, ref } from 'vue';
import { defineStore } from 'pinia';
import api from '@/api/client';
import { useNotesStore } from '@/stores/notes';

export const useNoteStore = defineStore('note', () => {
    const notesStore = useNotesStore();

    const note = ref(null);
    const viewedVersionId = ref(null);
    const savedSnapshot = ref(null);

    const relatedNotes = computed(() =>
        (note.value?.relatedIds ?? []).map((id) => notesStore.find(id)).filter(Boolean),
    );

    function snapshot() {
        return JSON.stringify({
            title: notesStore.find(note.value.id)?.title,
            aiAccess: notesStore.find(note.value.id)?.aiAccess,
            content: note.value.content,
            css: note.value.css,
        });
    }

    const isDirty = computed(() => note.value !== null && snapshot() !== savedSnapshot.value);

    const viewedVersion = computed(
        () => note.value?.versions.find((version) => version.id === viewedVersionId.value) ?? null,
    );

    async function load(id) {
        const { data } = await api.get(`/note/${id}`);

        viewedVersionId.value = null;
        note.value = { id, content: data.content, css: data.css, relatedIds: [], versions: data.versions };
        savedSnapshot.value = snapshot();
    }

    async function save() {
        const { id, content, css } = note.value;
        const saved = snapshot();

        await api.put(`/note/${id}/edit`, {
            title: notesStore.find(id)?.title,
            aiAccess: notesStore.find(id)?.aiAccess,
            content,
            css,
        });
        savedSnapshot.value = saved;

        const { data } = await api.get(`/note/${id}`);
        note.value.versions = data.versions;
    }

    async function exportPdf() {}

    function forgetNotes(ids) {
        if (!note.value) {
            return;
        }

        if (ids.has(note.value.id)) {
            clear();
        } else {
            note.value.relatedIds = note.value.relatedIds.filter((id) => !ids.has(id));
        }
    }

    function clear() {
        note.value = null;
        savedSnapshot.value = null;
        viewedVersionId.value = null;
    }

    function updateContent(content) {
        note.value.content = content;
    }

    function updateCss(css) {
        note.value.css = css;
    }

    function addRelated(id) {
        if (id !== note.value.id && !note.value.relatedIds.includes(id)) {
            note.value.relatedIds.push(id);
        }
    }

    function removeRelated(id) {
        note.value.relatedIds = note.value.relatedIds.filter((relatedId) => relatedId !== id);
    }

    function viewVersion(id) {
        viewedVersionId.value = id;
    }

    async function restoreViewedVersion() {
        const version = viewedVersion.value;

        if (version) {
            note.value.content = version.content;
            note.value.css = version.css;
            viewedVersionId.value = null;
            await save();
        }
    }

    return {
        note,
        relatedNotes,
        viewedVersion,
        isDirty,
        load,
        save,
        exportPdf,
        forgetNotes,
        clear,
        updateContent,
        updateCss,
        addRelated,
        removeRelated,
        viewVersion,
        restoreViewedVersion,
    };
});
