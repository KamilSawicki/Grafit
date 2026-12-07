<script setup>
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import AiDeniedBadge from '@/components/notes/AiDeniedBadge.vue';
import NoteTitle from '@/components/notes/NoteTitle.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import { t } from '@/i18n';
import { useNoteStore } from '@/stores/note';
import { AiAccess, useNotesStore } from '@/stores/notes';
import { noteKey, noteRoute } from '@/utils/noteKey';

const props = defineProps({
    query: {
        type: String,
        default: '',
    },
});

const router = useRouter();
const notesStore = useNotesStore();
const noteStore = useNoteStore();
const expandedIds = ref(new Set());
const noteToDelete = ref(null);

const deleteMessage = computed(() =>
    noteToDelete.value
        ? t('note.delete.message', {
              title: noteToDelete.value.title,
              subnotes: notesStore.descendantIdsOf(noteToDelete.value.id).size,
          })
        : '',
);

async function deleteNote() {
    const { id } = noteToDelete.value;
    const removedIds = new Set([id, ...notesStore.descendantIdsOf(id)]);

    noteToDelete.value = null;

    const wasSelected = removedIds.has(notesStore.selectedId);
    await notesStore.remove(id);
    noteStore.forgetNotes(removedIds);

    if (wasSelected) {
        await router.push({ name: 'home' });
    }
}

const normalizedQuery = computed(() => props.query.trim().toLowerCase());

function matches(note) {
    return (
        !normalizedQuery.value ||
        note.title.toLowerCase().includes(normalizedQuery.value) ||
        noteKey(note).toLowerCase().startsWith(normalizedQuery.value) ||
        notesStore.childrenOf(note.id).some(matches)
    );
}

function isExpanded(note) {
    return normalizedQuery.value !== '' || expandedIds.value.has(note.id);
}

const rows = computed(() => {
    const result = [];

    const walk = (parentId, depth) => {
        for (const note of notesStore.childrenOf(parentId)) {
            if (!matches(note)) {
                continue;
            }

            const hasChildren = notesStore.childrenOf(note.id).length > 0;
            const expanded = hasChildren && isExpanded(note);
            result.push({ note, depth, hasChildren, expanded });

            if (expanded) {
                walk(note.id, depth + 1);
            }
        }
    };
    walk(null, 0);

    return result;
});

function toggle(note) {
    const ids = new Set(expandedIds.value);

    if (ids.has(note.id)) {
        ids.delete(note.id);
    } else {
        ids.add(note.id);
    }

    expandedIds.value = ids;
}

const selectedAncestorIds = computed(() =>
    notesStore.selectedId ? notesStore.ancestorsOf(notesStore.selectedId).map((ancestor) => ancestor.id) : [],
);

watch(
    () => selectedAncestorIds.value.join('/'),
    () => {
        if (selectedAncestorIds.value.some((id) => !expandedIds.value.has(id))) {
            expandedIds.value = new Set([...expandedIds.value, ...selectedAncestorIds.value]);
        }
    },
    { immediate: true },
);
</script>

<template>
    <ul v-if="rows.length" class="note-tree" role="tree">
        <li
            v-for="row in rows"
            :key="row.note.id"
            class="note-tree__row"
            :class="{
                'note-tree__row--selected': row.note.id === notesStore.selectedId,
                'note-tree__row--ai-denied': row.note.aiAccess === AiAccess.DENY,
            }"
            :style="{ '--depth': row.depth }"
            role="treeitem"
            :aria-level="row.depth + 1"
            :aria-expanded="row.hasChildren ? row.expanded : undefined"
            :aria-selected="row.note.id === notesStore.selectedId"
            @click="router.push(noteRoute(row.note))"
        >
            <button
                v-if="row.hasChildren"
                type="button"
                class="note-tree__toggle"
                :aria-label="$t(row.expanded ? 'note_tree.collapse' : 'note_tree.expand')"
                @click.stop="toggle(row.note)"
            >
                {{ row.expanded ? '▾' : '▸' }}
            </button>
            <span v-else class="note-tree__toggle" />

            <NoteTitle :title="row.note.title" class="note-tree__title" />
            <span class="note-tree__key">{{ noteKey(row.note) }}</span>

            <AiDeniedBadge v-if="row.note.aiAccess === AiAccess.DENY" />
            <BaseButton
                v-if="row.note.id === notesStore.selectedId"
                variant="ghost"
                class="note-tree__delete"
                :title="$t('note_tree.delete')"
                :aria-label="$t('note_tree.delete')"
                @click.stop="noteToDelete = row.note"
            >
                ×
            </BaseButton>
        </li>
    </ul>

    <p v-else class="note-tree__empty">
        {{ normalizedQuery ? $t('note_tree.no_matches') : $t('note_tree.empty') }}
    </p>

    <ConfirmDialog
        v-if="noteToDelete"
        :title="$t('note.delete.title')"
        :message="deleteMessage"
        :confirm-label="$t('note.delete.confirm')"
        :cancel-label="$t('note.delete.cancel')"
        @confirm="deleteNote"
        @cancel="noteToDelete = null"
    />
</template>

<style lang="scss" scoped>
.note-tree {
    display: flex;
    flex-direction: column;
    gap: 1px;
    margin: 0;
    padding: 0;
    list-style: none;

    &__row {
        display: flex;
        align-items: center;
        gap: 6px;
        min-height: 30px;
        margin: 0 8px;
        padding: 0 6px 0 calc(4px + var(--depth) * 16px);
        border-radius: var(--radius-sm);
        font-size: 13.5px;
        cursor: pointer;

        &:hover {
            background: var(--color-hover);
        }

        &--selected,
        &--selected:hover {
            background: var(--color-selected);
            font-weight: 600;
        }

        &--ai-denied {
            color: var(--color-text-secondary);
        }
    }

    &__toggle {
        display: flex;
        flex: none;
        align-items: center;
        justify-content: center;
        width: 16px;
        height: 20px;
        padding: 0;
        border: none;
        background: transparent;
        color: var(--color-text-faint);
        font-size: 10px;
        cursor: pointer;
    }

    &__title {
        flex: 1;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    &__key {
        flex: none;
        color: var(--color-text-faint);
        font-family: var(--font-mono);
        font-size: 11px;
        font-weight: 400;
    }

    &__delete {
        width: 22px;
        height: 22px;
        padding: 0;
        font-size: 13px;

        &:hover {
            background: var(--color-danger-bg);
            color: var(--color-danger);
        }
    }

    &__empty {
        margin: 12px 16px;
        color: var(--color-text-muted);
        font-size: 13px;
    }
}
</style>
