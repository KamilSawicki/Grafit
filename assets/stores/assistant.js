import { computed, reactive, ref } from 'vue';
import { defineStore } from 'pinia';
import api from '@/api/client';
import { useNoteStore } from '@/stores/note';

function chatError(response) {
    if (response?.status === 404) {
        return 'unavailable';
    }

    return response?.data?.error ?? (response?.status === 504 ? 'timeout' : 'failed');
}

export const useAssistantStore = defineStore('assistant', () => {
    const noteStore = useNoteStore();

    const keys = ref({ own: null, system: null, providers: [] });
    const conversations = reactive({});

    const activeKey = computed(() => {
        if (keys.value.own) {
            return { ...keys.value.own, source: 'own' };
        }

        return keys.value.system ? { ...keys.value.system, source: 'system' } : null;
    });

    const isAvailable = computed(() => activeKey.value !== null);

    function providerLabel(id) {
        return keys.value.providers.find((provider) => provider.id === id)?.label ?? id;
    }

    async function loadKeys() {
        const { data } = await api.get('/ai-keys');

        keys.value = data;
    }

    async function saveKey(scope, payload) {
        const { data } = await api.put(`/ai-keys/${scope}`, payload);

        keys.value[scope] = data;
    }

    async function removeKey(scope) {
        await api.delete(`/ai-keys/${scope}`);

        keys.value[scope] = null;
    }

    function conversation(noteId) {
        conversations[noteId] ??= { messages: [], loaded: false, pending: false, error: null };

        return conversations[noteId];
    }

    async function load(noteId) {
        const current = conversation(noteId);

        if (current.pending) {
            return;
        }

        try {
            const { data } = await api.get(`/note/${noteId}/chat`);

            current.messages = data;
            current.error = null;
        } catch (error) {
            current.error = error.response?.status === 404 ? 'unavailable' : 'load';
        } finally {
            current.loaded = true;
        }
    }

    async function ask(noteId, message) {
        const current = conversation(noteId);
        const draft = { id: `draft-${Date.now()}`, role: 'user', content: message, draft: true };

        current.messages.push(draft);
        current.pending = true;
        current.error = null;

        try {
            if (noteStore.note?.id === noteId) {
                await noteStore.flushAutosave();
            }

            const { data } = await api.post(`/note/${noteId}/chat`, { message });

            current.messages = [...current.messages.filter((item) => item.id !== draft.id), ...data.messages];

            await noteStore.sync().catch(() => {});

            return true;
        } catch (error) {
            current.messages = current.messages.filter((item) => item.id !== draft.id);
            current.error = chatError(error.response);

            return false;
        } finally {
            current.pending = false;
        }
    }

    async function clear(noteId) {
        await api.delete(`/note/${noteId}/chat`);

        conversation(noteId).messages = [];
    }

    return {
        keys,
        activeKey,
        isAvailable,
        providerLabel,
        loadKeys,
        saveKey,
        removeKey,
        conversation,
        load,
        ask,
        clear,
    };
});
