<script setup>
defineProps({
    toolbar: {
        type: Object,
        required: true,
    },
});

defineEmits(['action']);

const ALIGN_LINES = {
    alignLeft: ['M3 4h10', 'M3 8h6', 'M3 12h8'],
    alignCenter: ['M3 4h10', 'M5 8h6', 'M4 12h8'],
    alignRight: ['M3 4h10', 'M7 8h6', 'M5 12h8'],
};

const translationKey = (id) => id.replace(/[A-Z]/g, (letter) => `_${letter.toLowerCase()}`);
</script>

<template>
    <div class="context-toolbar" role="toolbar" :aria-label="$t('editor.context.label', { name: toolbar.title })">
        <span class="context-toolbar__title">{{ toolbar.title }}</span>
        <div v-for="group in toolbar.groups" :key="group.name" class="context-toolbar__group">
            <button
                v-for="action in group.actions"
                :key="action.id"
                type="button"
                class="context-toolbar__button"
                :class="{
                    'context-toolbar__button--danger': group.name === 'delete',
                    'context-toolbar__button--glyph': group.name === 'align',
                }"
                :title="$t(`editor.context.actions.${translationKey(action.id)}`)"
                :disabled="!action.enabled"
                @mousedown.prevent
                @click="$emit('action', action.id)"
            >
                <svg
                    v-if="group.name === 'align'"
                    width="16"
                    height="16"
                    viewBox="0 0 16 16"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.5"
                    stroke-linecap="round"
                    aria-hidden="true"
                >
                    <path v-for="line in ALIGN_LINES[action.id]" :key="line" :d="line" />
                </svg>
                <template v-else>
                    <span class="context-toolbar__sign" aria-hidden="true">{{
                        group.name === 'delete' ? '−' : '+'
                    }}</span>
                    {{
                        $t(
                            `editor.context.${toolbar.context.kind === 'table' ? 'buttons' : 'actions'}.${translationKey(action.id)}`,
                        )
                    }}
                </template>
            </button>
        </div>
    </div>
</template>

<style lang="scss" scoped>
.context-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px 10px;
    padding: 5px 16px;
    border-bottom: 1px solid var(--color-divider);
    background: var(--color-bg-sunken);
    font-size: 12px;

    &__title {
        color: var(--color-text-muted);
        font-size: 11.5px;
        font-weight: 600;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }

    &__group {
        display: flex;
        flex-wrap: wrap;
        gap: 2px;

        & + & {
            padding-left: 10px;
            border-left: 1px solid var(--color-divider);
        }
    }

    &__button {
        display: inline-flex;
        align-items: center;
        gap: 3px;
        height: 24px;
        padding: 0 8px;
        border: none;
        border-radius: var(--radius-sm);
        background: transparent;
        color: var(--color-text-control);
        font-size: 12px;
        white-space: nowrap;
        cursor: pointer;

        &:hover:not(:disabled) {
            background: var(--color-hover-subtle);
        }

        &:disabled {
            opacity: 0.4;
            cursor: default;
        }

        &--danger {
            color: var(--color-danger);
        }

        &--glyph {
            min-width: 26px;
            padding: 0 4px;
        }
    }

    &__sign {
        color: var(--color-accent);
        font-weight: 600;
    }

    &__button--danger &__sign {
        color: inherit;
    }
}
</style>
