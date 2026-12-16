import { useRouter } from 'vue-router';
import { useNotesStore } from '@/stores/notes';
import { noteRoute } from '@/utils/noteKey';

const TASK_KEY_PATTERN = /^(T-[1-9]\d*)-([1-9]\d*)$/;

export function useNoteLinks() {
    const router = useRouter();
    const notesStore = useNotesStore();

    function target(key) {
        const task = TASK_KEY_PATTERN.exec(key);
        const note = notesStore.findByKey(task ? task[1] : key);

        return note ? noteRoute(note, task ? Number(task[2]) : null) : null;
    }

    function noteLink(key) {
        const route = target(key);

        return route ? router.resolve(route).href : null;
    }

    function openNoteLink(event) {
        const link = event.target.closest('a[data-note-key]');

        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        const route = target(link.dataset.taskKey ?? link.dataset.noteKey);

        if (route) {
            event.preventDefault();
            router.push(route);
        }
    }

    return { noteLink, openNoteLink };
}
