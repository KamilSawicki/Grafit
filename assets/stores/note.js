import { computed, ref } from 'vue';
import { defineStore } from 'pinia';
import api from '@/api/client';
import { useNotesStore } from '@/stores/notes';

const AUTOSAVE_DELAY = 10_000;

export const useNoteStore = defineStore('note', () => {
    const notesStore = useNotesStore();

    const note = ref(null);
    const viewedVersionId = ref(null);
    const savedSnapshot = ref(null);
    const autosaveStatus = ref(null);
    const autosavedAt = ref(null);
    const isExporting = ref(false);
    let autosaveTimer = null;
    let autosaveRequest = null;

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

        cancelAutosave();
        viewedVersionId.value = null;
        note.value = {
            id,
            content: data.content,
            css: data.css,
            relatedIds: data.relatedIds,
            versions: data.versions,
        };
        savedSnapshot.value = data.autosave ? null : snapshot();
    }

    async function save() {
        const { id, content, css } = note.value;
        const saved = snapshot();

        cancelAutosave();
        await autosaveRequest?.catch(() => {});

        await api.put(`/note/${id}/edit`, {
            title: notesStore.find(id)?.title,
            aiAccess: notesStore.find(id)?.aiAccess,
            content,
            css,
        });
        savedSnapshot.value = saved;
        autosaveStatus.value = null;

        const { data } = await api.get(`/note/${id}`);
        note.value.versions = data.versions;
    }

    async function uploadAttachment(file) {
        const form = new FormData();
        form.append('file', file);
        const { data } = await api.post(`/note/${note.value.id}/attachments`, form);

        return data;
    }

    async function exportPdf({ anonymous }) {
        if (isDirty.value) {
            await save();
        }

        isExporting.value = true;

        try {
            const response = await api.get(`/note/${note.value.id}/export`, {
                params: { anonymous: anonymous ? 1 : 0 },
                responseType: 'blob',
            });
            const filename = /filename="?([^";]+)"?/.exec(response.headers['content-disposition'] ?? '')?.[1];
            const url = URL.createObjectURL(response.data);
            const link = Object.assign(document.createElement('a'), { href: url, download: filename ?? 'note.pdf' });
            link.click();
            URL.revokeObjectURL(url);
        } finally {
            isExporting.value = false;
        }
    }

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

    function cancelAutosave() {
        clearTimeout(autosaveTimer);
        autosaveTimer = null;
        autosaveStatus.value = null;
    }

    async function autosave() {
        if (!isDirty.value) {
            return;
        }

        const { id, content } = note.value;

        autosaveStatus.value = 'saving';
        autosaveRequest = api.put(`/note/${id}/autosave`, { content });

        try {
            await autosaveRequest;

            if (note.value?.id === id) {
                autosaveStatus.value = 'saved';
                autosavedAt.value = new Date().toISOString();
            }
        } catch {
            if (note.value?.id === id) {
                autosaveStatus.value = 'error';
            }
        }
    }

    function clear() {
        cancelAutosave();
        note.value = null;
        savedSnapshot.value = null;
        viewedVersionId.value = null;
    }

    function updateContent(content) {
        note.value.content = content;
        clearTimeout(autosaveTimer);
        autosaveTimer = setTimeout(autosave, AUTOSAVE_DELAY);
    }

    function updateCss(css) {
        note.value.css = css;
    }

    async function addRelated(id) {
        const noteId = note.value.id;

        if (id === noteId || note.value.relatedIds.includes(id)) {
            return;
        }

        await api.post(`/note/${noteId}/related`, { noteId: id });

        if (note.value?.id === noteId && !note.value.relatedIds.includes(id)) {
            note.value.relatedIds.push(id);
        }
    }

    async function removeRelated(id) {
        const noteId = note.value.id;

        await api.delete(`/note/${noteId}/related/${id}`);

        if (note.value?.id === noteId) {
            note.value.relatedIds = note.value.relatedIds.filter((relatedId) => relatedId !== id);
        }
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
        autosaveStatus,
        autosavedAt,
        load,
        save,
        isExporting,
        uploadAttachment,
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
