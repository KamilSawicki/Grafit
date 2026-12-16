import { computed, ref } from 'vue';
import { defineStore } from 'pinia';
import api from '@/api/client';
import { noteKey, parseNoteKey } from '@/utils/noteKey';
import { displayTitle } from '@/utils/noteTitle';

export const AiAccess = Object.freeze({
    FULL: 'full',
    DENY: 'deny',
    READ: 'read',
});

export const NoteType = Object.freeze({
    NOTE: 'note',
    TODO: 'todo',
});

export const useNotesStore = defineStore('notes', () => {
    const notes = ref([]);
    const selectedId = ref(null);

    const childrenByParentId = computed(() => {
        const children = new Map();

        for (const note of notes.value) {
            if (!children.has(note.parentId)) {
                children.set(note.parentId, []);
            }
            children.get(note.parentId).push(note);
        }

        return children;
    });

    const notesById = computed(() => new Map(notes.value.map((note) => [note.id, note])));
    const notesByNumber = computed(() => new Map(notes.value.map((note) => [note.number, note])));

    let etag = null;

    async function load() {
        const response = await api.get('/note');

        notes.value = response.data;
        etag = response.headers.etag ?? null;
    }

    async function refresh(keepLocalId = null) {
        const response = await api.get('/note');

        if (response.headers.etag && response.headers.etag === etag) {
            return;
        }

        const local = find(keepLocalId);

        notes.value = response.data.map((note) =>
            note.id === local?.id ? { ...note, title: local.title, aiAccess: local.aiAccess } : note,
        );
        etag = local ? null : (response.headers.etag ?? null);
    }

    function childrenOf(parentId) {
        return childrenByParentId.value.get(parentId) ?? [];
    }

    function find(id) {
        return notesById.value.get(id) ?? null;
    }

    function findByNumber(number) {
        return notesByNumber.value.get(number) ?? null;
    }

    function findByKey(key) {
        const note = findByNumber(parseNoteKey(key));

        return note && noteKey(note) === key ? note : null;
    }

    function ancestorsOf(id) {
        const ancestors = [];
        let parent = find(find(id)?.parentId);

        while (parent) {
            ancestors.unshift(parent);
            parent = find(parent.parentId);
        }

        return ancestors;
    }

    function pathOf(id) {
        return ancestorsOf(id)
            .map((ancestor) => displayTitle(ancestor.title))
            .join(' / ');
    }

    function descendantIdsOf(id) {
        const ids = new Set();
        const walk = (parentId) => {
            for (const child of childrenOf(parentId)) {
                ids.add(child.id);
                walk(child.id);
            }
        };
        walk(id);

        return ids;
    }

    async function move(id, parentId) {
        const note = find(id);

        if (note && parentId !== id && !descendantIdsOf(id).has(parentId)) {
            await api.put(`/note/${id}/move`, { parentId });
            note.parentId = parentId;
        }
    }

    async function create(title, type = NoteType.NOTE) {
        const { data } = await api.post('/note/create', { title, content: '', type });
        const note = {
            id: String(data.note),
            number: data.number,
            type: data.type,
            title,
            parentId: null,
            aiAccess: AiAccess.FULL,
            version: data.version,
        };

        notes.value.push(note);

        return note;
    }

    async function remove(id) {
        await api.delete(`/note/${id}`);

        const removedIds = new Set([id, ...descendantIdsOf(id)]);

        notes.value = notes.value.filter((note) => !removedIds.has(note.id));

        return removedIds;
    }

    function select(id) {
        selectedId.value = id;
    }

    function rename(id, title) {
        const note = find(id);

        if (note) {
            note.title = title;
        }
    }

    function setAiAccess(id, aiAccess) {
        const note = find(id);

        if (note) {
            note.aiAccess = aiAccess;
        }
    }

    return {
        notes,
        selectedId,
        load,
        refresh,
        childrenOf,
        find,
        findByKey,
        ancestorsOf,
        pathOf,
        descendantIdsOf,
        select,
        rename,
        setAiAccess,
        move,
        create,
        remove,
    };
});
