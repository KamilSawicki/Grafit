<script setup>
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { useRoute } from 'vue-router';
import BaseButton from '@/components/ui/BaseButton.vue';
import { indentTask, insertTask, moveTask, outdentTask, removeTask, tasksOf, updateTask } from '@/editor/tasks';
import { useNoteStore } from '@/stores/note';
import { useNotesStore } from '@/stores/notes';
import { taskKey } from '@/utils/noteKey';

const route = useRoute();
const noteStore = useNoteStore();
const notesStore = useNotesStore();
const element = useTemplateRef('element');

const summary = computed(() => notesStore.find(noteStore.note.id));
const tasks = computed(() => tasksOf(noteStore.note.content));
const doneCount = computed(() => tasks.value.filter((task) => task.done).length);
const dragged = ref(null);
const dropTarget = ref(null);

function subtreeOf(index) {
    const task = tasks.value[index];
    let end = index + 1;

    while (end < tasks.value.length && tasks.value[end].depth > task.depth) {
        end++;
    }

    return tasks.value.slice(index, end);
}

const draggedLines = computed(() => {
    const index = tasks.value.findIndex((task) => task.line === dragged.value?.line);

    return new Set(index === -1 ? [] : subtreeOf(index).map((task) => task.line));
});

function sibling(index, step) {
    const depth = tasks.value[index].depth;

    for (let other = index + step; other >= 0 && other < tasks.value.length; other += step) {
        if (tasks.value[other].depth < depth) {
            return null;
        }
        if (tasks.value[other].depth === depth) {
            return tasks.value[other];
        }
    }

    return null;
}

function move(task, target, position, caret = null) {
    const result = target && moveTask(noteStore.note.content, task.line, target.line, position);

    if (result) {
        noteStore.updateContent(result.content);
        focusLine(result.line, caret);
    }
}

function onDragStart(event, task) {
    dragged.value = task;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', keyOf(task) ?? task.text);
    event.dataTransfer.setDragImage(event.target.closest('.todo__task'), 16, 14);
}

function onDragOver(event, task, index) {
    if (dragged.value === null) {
        return;
    }

    const rect = event.currentTarget.getBoundingClientRect();
    const next = tasks.value[index + 1];
    let target = { line: task.line, position: event.clientY < rect.top + rect.height / 2 ? 'before' : 'after' };

    if (target.position === 'after' && next && next.depth > task.depth) {
        target = { line: next.line, position: 'before' };
    }

    if (draggedLines.value.has(target.line)) {
        dropTarget.value = null;

        return;
    }

    event.preventDefault();
    event.dataTransfer.dropEffect = 'move';
    dropTarget.value = target;
}

function onDrop(event) {
    event.preventDefault();

    if (dragged.value && dropTarget.value) {
        move(dragged.value, { line: dropTarget.value.line }, dropTarget.value.position);
    }

    onDragEnd();
}

function onDragEnd() {
    dragged.value = null;
    dropTarget.value = null;
}

function keyOf(task) {
    return task.number === null ? null : taskKey(summary.value, task.number);
}

async function focusLine(line, position = null) {
    await nextTick();

    const input = element.value?.querySelector(`input[data-line="${line}"]`);

    if (input) {
        input.focus();
        const caret = position ?? input.value.length;
        input.setSelectionRange(caret, caret);
    }
}

function setText(task, text) {
    noteStore.updateContent(updateTask(noteStore.note.content, task.line, { text }));
}

function add(after = null) {
    const { content, line } = insertTask(noteStore.note.content, after?.line ?? null, {
        number: noteStore.nextTaskNumber(),
    });

    noteStore.updateContent(content);
    focusLine(line);
}

function changeLevel(task, change, caret) {
    const content = change(noteStore.note.content, task.line);

    if (content !== null) {
        noteStore.updateContent(content);
        focusLine(task.line, caret);
    }
}

function onKeydown(event, task, index) {
    const caret = event.target.selectionStart;

    if (event.isComposing) {
        return;
    }

    if (event.altKey && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
        event.preventDefault();
        const up = event.key === 'ArrowUp';
        move(task, sibling(index, up ? -1 : 1), up ? 'before' : 'after', caret);
    } else if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        add(task);
    } else if (event.key === 'Tab') {
        event.preventDefault();
        changeLevel(task, event.shiftKey ? outdentTask : indentTask, caret);
    } else if (event.key === 'Backspace' && task.text === '' && tasks.value.length > 1) {
        event.preventDefault();
        noteStore.updateContent(removeTask(noteStore.note.content, task.line));
        focusLine(tasks.value[Math.max(0, index - 1)].line);
    } else if (event.key === 'ArrowUp' && index > 0) {
        event.preventDefault();
        focusLine(tasks.value[index - 1].line, caret);
    } else if (event.key === 'ArrowDown' && index < tasks.value.length - 1) {
        event.preventDefault();
        focusLine(tasks.value[index + 1].line, caret);
    }
}

watch(
    () => [route.hash, tasks.value.length],
    async ([hash]) => {
        await nextTick();

        const row = hash ? element.value?.querySelector(`[data-task-key="${CSS.escape(hash.slice(1))}"]`) : null;
        row?.scrollIntoView({ block: 'center' });
    },
    { immediate: true },
);

defineExpose({ element });
</script>

<template>
    <div ref="element" class="todo">
        <div class="todo__body">
            <p class="todo__summary">{{ $t('todo.summary', { done: doneCount, total: tasks.length }) }}</p>

            <ul v-if="tasks.length > 0" class="todo__list">
                <li
                    v-for="(task, index) in tasks"
                    :key="`${task.line}:${task.number}`"
                    class="todo__task"
                    :class="{
                        'todo__task--done': task.done,
                        'todo__task--target': keyOf(task) !== null && route.hash === `#${keyOf(task)}`,
                        'todo__task--dragging': draggedLines.has(task.line),
                        'todo__task--drop-before': dropTarget?.line === task.line && dropTarget.position === 'before',
                        'todo__task--drop-after': dropTarget?.line === task.line && dropTarget.position === 'after',
                    }"
                    :style="{ '--depth': task.depth }"
                    :data-source-line="task.line"
                    :data-task-key="keyOf(task)"
                    @dragover="onDragOver($event, task, index)"
                    @drop="onDrop"
                >
                    <span
                        class="todo__handle"
                        draggable="true"
                        :title="$t('todo.drag')"
                        @dragstart="onDragStart($event, task)"
                        @dragend="onDragEnd"
                    />
                    <input
                        type="checkbox"
                        class="todo__checkbox"
                        :checked="task.done"
                        :aria-label="$t('todo.done', { task: task.text })"
                        @change="noteStore.toggleTask(task.line)"
                    />
                    <span v-if="keyOf(task)" class="todo__key">{{ keyOf(task) }}</span>
                    <input
                        type="text"
                        class="todo__text"
                        :value="task.text"
                        :data-line="task.line"
                        :placeholder="$t('todo.placeholder', {}, 'fields')"
                        :aria-label="$t('todo.text', {}, 'fields')"
                        @input="setText(task, $event.target.value)"
                        @keydown="onKeydown($event, task, index)"
                    />
                </li>
            </ul>

            <p v-else class="todo__empty">{{ $t('todo.empty') }}</p>

            <BaseButton class="todo__add" @click="add()">{{ $t('todo.add') }}</BaseButton>
            <p class="todo__hint">{{ $t('todo.hint') }}</p>
        </div>
    </div>
</template>

<style lang="scss" scoped>
.todo {
    flex: 1;
    min-width: 0;
    overflow: auto;

    &__body {
        max-width: 740px;
        margin: 0 auto;
        padding: 32px 40px;
    }

    &__summary {
        margin: 0 0 16px;
        color: var(--color-text-muted);
        font-size: 13px;
    }

    &__list {
        margin: 0 0 16px;
        padding: 0;
        list-style: none;
    }

    &__task {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 3px 6px 3px calc(var(--depth) * 24px);
        border-radius: 6px;

        &:focus-within {
            background: var(--color-hover-subtle);
        }

        &--target {
            background: var(--color-accent-soft);
        }

        &--dragging {
            opacity: 0.4;
        }

        &--drop-before {
            box-shadow: inset 0 2px 0 var(--color-accent);
        }

        &--drop-after {
            box-shadow: inset 0 -2px 0 var(--color-accent);
        }
    }

    &__handle {
        flex: none;
        width: 14px;
        color: var(--color-text-faint);
        font-size: 13px;
        line-height: 1;
        text-align: center;
        cursor: grab;
        user-select: none;
        opacity: 0;

        &::before {
            content: '⠿';
        }

        .todo__task:hover &,
        .todo__task:focus-within & {
            opacity: 1;
        }
    }

    &__checkbox {
        flex: none;
        margin: 0;
        cursor: pointer;
    }

    &__key {
        flex: none;
        color: var(--color-text-faint);
        font-family: var(--font-mono);
        font-size: 11.5px;
    }

    &__text {
        flex: 1;
        min-width: 0;
        padding: 3px 0;
        border: none;
        outline: none;
        background: transparent;
        color: var(--color-text);
        font: inherit;
        font-size: 14.5px;
    }

    &__task--done &__text {
        color: var(--color-text-muted);
        text-decoration: line-through;
    }

    &__empty,
    &__hint {
        color: var(--color-text-muted);
        font-size: 13px;
    }

    &__hint {
        margin: 12px 0 0;
        font-size: 12px;
    }
}
</style>
