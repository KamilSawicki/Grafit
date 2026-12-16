<script setup>
import { onUnmounted, ref, useTemplateRef, watch } from 'vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import { NoteType } from '@/stores/notes';

const emit = defineEmits(['create']);

const isOpen = ref(false);
const root = useTemplateRef('root');

function create(type) {
    isOpen.value = false;
    emit('create', type);
}

function onDocumentPointerDown(event) {
    if (!root.value.contains(event.target)) {
        isOpen.value = false;
    }
}

function onDocumentKeydown(event) {
    if (event.key === 'Escape') {
        isOpen.value = false;
    }
}

watch(isOpen, (open) => {
    const method = open ? 'addEventListener' : 'removeEventListener';
    document[method]('pointerdown', onDocumentPointerDown);
    document[method]('keydown', onDocumentKeydown);
});

onUnmounted(() => {
    document.removeEventListener('pointerdown', onDocumentPointerDown);
    document.removeEventListener('keydown', onDocumentKeydown);
});
</script>

<template>
    <div ref="root" class="new-note">
        <BaseButton
            square
            class="new-note__main"
            :title="$t('sidebar.new.label')"
            :aria-label="$t('sidebar.new.label')"
            @click="create(NoteType.NOTE)"
        >
            +
        </BaseButton>
        <BaseButton
            class="new-note__toggle"
            :active="isOpen"
            :title="$t('sidebar.new.more')"
            :aria-label="$t('sidebar.new.more')"
            :aria-expanded="isOpen"
            aria-haspopup="menu"
            @click="isOpen = !isOpen"
        >
            ▾
        </BaseButton>

        <div v-if="isOpen" class="new-note__menu" role="menu">
            <button type="button" class="new-note__item" role="menuitem" @click="create(NoteType.NOTE)">
                <span class="new-note__label">{{ $t('sidebar.new.note') }}</span>
                <span class="new-note__description">{{ $t('sidebar.new.note_description') }}</span>
            </button>
            <button type="button" class="new-note__item" role="menuitem" @click="create(NoteType.TODO)">
                <span class="new-note__label">{{ $t('sidebar.new.todo') }}</span>
                <span class="new-note__description">{{ $t('sidebar.new.todo_description') }}</span>
            </button>
        </div>
    </div>
</template>

<style lang="scss" scoped>
.new-note {
    position: relative;
    display: flex;

    &__main {
        border-right: none;
        border-radius: var(--radius-sm) 0 0 var(--radius-sm);
    }

    &__toggle {
        width: 20px;
        padding: 0;
        border-radius: 0 var(--radius-sm) var(--radius-sm) 0;
        font-size: 10px;
    }

    &__menu {
        position: absolute;
        top: calc(100% + 6px);
        left: 0;
        z-index: 20;
        display: flex;
        flex-direction: column;
        width: 250px;
        padding: 6px;
        border: 1px solid var(--color-border);
        border-radius: 10px;
        background: var(--color-surface);
        box-shadow: var(--shadow-popover);
    }

    &__item {
        display: flex;
        flex-direction: column;
        gap: 2px;
        padding: 9px 10px;
        border: none;
        border-radius: 7px;
        background: transparent;
        text-align: left;
        cursor: pointer;

        &:hover {
            background: var(--color-hover-subtle);
        }
    }

    &__label {
        color: var(--color-text);
        font-size: 13px;
        font-weight: 500;
    }

    &__description {
        color: var(--color-text-muted);
        font-size: 12px;
        line-height: 1.4;
    }
}
</style>
