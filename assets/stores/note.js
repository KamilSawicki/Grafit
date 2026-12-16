import { computed, ref } from 'vue';
import { defineStore } from 'pinia';
import api from '@/api/client';
import { numberTasks, toggleTask as toggleTaskLine } from '@/editor/tasks';
import { NoteType, useNotesStore } from '@/stores/notes';

const AUTOSAVE_DELAY = 10_000;

export const useNoteStore = defineStore('note', () => {
    const notesStore = useNotesStore();

    const note = ref(null);
    const viewedVersionId = ref(null);
    const savedSnapshot = ref(null);
    const autosaveStatus = ref(null);
    const autosavedAt = ref(null);
    const isExporting = ref(false);
    const remoteChange = ref(null);
    let autosaveTimer = null;
    let writes = Promise.resolve();
    let pendingWrites = 0;
    let base = null;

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
        await flushAutosave();

        const { data } = await api.get(`/note/${id}`);

        cancelAutosave();
        viewedVersionId.value = null;
        remoteChange.value = null;
        apply(id, data);
    }

    function apply(id, data) {
        notesStore.rename(id, data.title);
        notesStore.setAiAccess(id, data.aiAccess);
        note.value = {
            id,
            type: data.type,
            lastTask: data.lastTask,
            version: data.version,
            content: data.content,
            css: data.css,
            relatedIds: data.relatedIds,
            versions: data.versions,
        };
        base = serverState(data);
        savedSnapshot.value = data.autosave ? null : snapshot();
    }

    function serverState({ title, aiAccess, content, css }) {
        return { title, aiAccess, content, css };
    }

    function sameState(a, b) {
        return JSON.stringify(a) === JSON.stringify(b);
    }

    function write(id, request) {
        pendingWrites++;

        const result = writes
            .then(() => {
                if (note.value?.id !== id) {
                    throw new Error(`Note ${id} is no longer open.`);
                }

                return request(note.value.version);
            })
            .finally(() => pendingWrites--);
        writes = result.catch(() => {});

        return result;
    }

    async function save() {
        if (note.value.type === NoteType.TODO) {
            const numbered = numberTasks(note.value.content, note.value.lastTask);
            note.value.content = numbered.content;
            note.value.lastTask = numbered.lastTask;
        }

        const { id, content, css, lastTask } = note.value;
        const saved = snapshot();
        const payload = {
            title: notesStore.find(id)?.title,
            aiAccess: notesStore.find(id)?.aiAccess,
            content,
            css,
            lastTask,
        };

        cancelAutosave();

        try {
            const { data } = await write(id, (version) => api.put(`/note/${id}/edit`, { ...payload, version }));

            if (note.value?.id !== id) {
                return false;
            }
            note.value.version = data.version;
            base = serverState(payload);
        } catch (error) {
            if (error.response?.status === 409) {
                return (await showRemoteChange(id, true)) && save();
            }
            throw error;
        }
        savedSnapshot.value = saved;
        autosaveStatus.value = null;

        const { data } = await api.get(`/note/${id}`);
        if (note.value?.id === id) {
            note.value.versions = data.versions;
        }

        return true;
    }

    async function saveTitle() {
        const id = note.value?.id;
        const title = notesStore.find(id)?.title;

        if (id === undefined || title === base.title) {
            return;
        }

        try {
            const { data } = await write(id, (version) => api.put(`/note/${id}/title`, { title, version }));

            if (note.value?.id !== id) {
                return;
            }
            note.value.version = data.version;
            base = { ...base, title };

            if (savedSnapshot.value !== null) {
                savedSnapshot.value = JSON.stringify({ ...JSON.parse(savedSnapshot.value), title });
            }
        } catch (error) {
            if (error.response?.status !== 409) {
                throw error;
            }
            if (note.value?.id === id && (await showRemoteChange(id, true))) {
                await saveTitle();
            }
        }
    }

    async function sync() {
        const id = note.value?.id ?? null;
        const dirty = id !== null && isDirty.value;

        await notesStore.refresh(dirty ? id : null);

        if (id === null || note.value?.id !== id || pendingWrites > 0 || remoteChange.value?.conflict) {
            return;
        }
        if (notesStore.find(id)?.version > note.value.version) {
            await showRemoteChange(id, dirty);
        }
    }

    async function showRemoteChange(id, dirty) {
        const edited = [note.value.content, note.value.css];
        const { data } = await api.get(`/note/${id}`);

        if (note.value?.id !== id || pendingWrites > 0 || data.version <= note.value.version) {
            return false;
        }
        if (sameState(serverState(data), base)) {
            note.value.version = data.version;

            return true;
        }

        const change = { authorName: data.updatedBy, updatedAt: data.updatedAt };

        if (dirty || !sameState(edited, [note.value.content, note.value.css])) {
            cancelAutosave();
            remoteChange.value = { ...change, conflict: true, data };
        } else {
            apply(id, data);
            remoteChange.value = { ...change, conflict: false };
        }

        return false;
    }

    function acceptRemoteChange() {
        const { data } = remoteChange.value;

        remoteChange.value = null;
        apply(note.value.id, data);
    }

    async function keepLocalChanges() {
        note.value.version = remoteChange.value.data.version;
        remoteChange.value = null;
        await save();
    }

    function dismissRemoteChange() {
        remoteChange.value = null;
    }

    async function uploadAttachment(file) {
        const form = new FormData();
        form.append('file', file);
        const { data } = await api.post(`/note/${note.value.id}/attachments`, form);

        return data;
    }

    async function exportPdf({ anonymous }) {
        if (isDirty.value && !(await save())) {
            return;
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
        if (!isDirty.value || remoteChange.value?.conflict) {
            return;
        }

        const { id, content, lastTask } = note.value;

        autosaveStatus.value = 'saving';

        try {
            const { data } = await write(id, (version) =>
                api.put(`/note/${id}/autosave`, { content, lastTask, version }),
            );

            if (note.value?.id === id) {
                note.value.version = data.version;
                base = { ...base, content };
                autosaveStatus.value = 'saved';
                autosavedAt.value = new Date().toISOString();
            }
        } catch (error) {
            if (note.value?.id !== id) {
                return;
            }
            if (error.response?.status === 409) {
                autosaveStatus.value = null;
                if (await showRemoteChange(id, true)) {
                    await autosave();
                }
            } else {
                autosaveStatus.value = 'error';
            }
        }
    }

    async function flushAutosave() {
        if (autosaveTimer !== null) {
            clearTimeout(autosaveTimer);
            autosaveTimer = null;
            await autosave();
        }
        await writes;
    }

    function clear() {
        cancelAutosave();
        note.value = null;
        savedSnapshot.value = null;
        viewedVersionId.value = null;
        remoteChange.value = null;
        base = null;
    }

    function updateContent(content) {
        note.value.content = content;
        clearTimeout(autosaveTimer);
        autosaveTimer = setTimeout(autosave, AUTOSAVE_DELAY);

        if (remoteChange.value && !remoteChange.value.conflict) {
            remoteChange.value = null;
        }
    }

    function nextTaskNumber() {
        return ++note.value.lastTask;
    }

    async function toggleTask(line) {
        updateContent(toggleTaskLine(note.value.content, line));
        await save();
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
        remoteChange,
        autosaveStatus,
        autosavedAt,
        load,
        save,
        saveTitle,
        sync,
        flushAutosave,
        acceptRemoteChange,
        keepLocalChanges,
        dismissRemoteChange,
        isExporting,
        uploadAttachment,
        exportPdf,
        forgetNotes,
        clear,
        updateContent,
        nextTaskNumber,
        toggleTask,
        updateCss,
        addRelated,
        removeRelated,
        viewVersion,
        restoreViewedVersion,
    };
});
