<script setup>
import { onUnmounted, ref, useTemplateRef, watch } from 'vue';
import DiagramIcon from '@/components/ui/icons/DiagramIcon.vue';
import { DIAGRAM_TYPES } from '@/editor/diagrams';

defineProps({
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['command']);

const isOpen = ref(false);
const root = useTemplateRef('root');

function choose(type) {
    isOpen.value = false;
    emit('command', `diagram:${type}`);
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
    <div ref="root" class="diagram-menu">
        <button
            type="button"
            class="diagram-menu__toggle"
            :class="{ 'diagram-menu__toggle--open': isOpen }"
            :title="$t('editor.tools.diagram')"
            :aria-label="$t('editor.tools.diagram')"
            :aria-expanded="isOpen"
            aria-haspopup="menu"
            :disabled="disabled"
            @mousedown.prevent
            @click="isOpen = !isOpen"
        >
            <DiagramIcon />
            <span class="diagram-menu__caret" aria-hidden="true">▾</span>
        </button>
        <div v-if="isOpen" class="diagram-menu__list" role="menu">
            <button
                v-for="type in DIAGRAM_TYPES"
                :key="type"
                type="button"
                class="diagram-menu__item"
                role="menuitem"
                @mousedown.prevent
                @click="choose(type)"
            >
                <span class="diagram-menu__label">{{ $t(`editor.diagram.types.${type}.label`) }}</span>
                <span class="diagram-menu__description">{{ $t(`editor.diagram.types.${type}.description`) }}</span>
            </button>
        </div>
    </div>
</template>

<style lang="scss" scoped>
.diagram-menu {
    position: relative;

    &__toggle {
        display: flex;
        align-items: center;
        gap: 2px;
        height: 28px;
        padding: 0 5px 0 7px;
        border: none;
        border-radius: var(--radius-sm);
        background: transparent;
        color: var(--color-text-control);
        cursor: pointer;

        &:hover:not(:disabled),
        &--open {
            background: var(--color-hover-subtle);
        }

        &:disabled {
            opacity: 0.4;
            cursor: default;
        }
    }

    &__caret {
        font-size: 9px;
    }

    &__list {
        position: absolute;
        top: calc(100% + 6px);
        left: 0;
        z-index: 20;
        display: flex;
        flex-direction: column;
        width: 260px;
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
        padding: 8px 10px;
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
