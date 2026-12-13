<script setup>
const props = defineProps({
    edge: {
        type: String,
        required: true,
        validator: (edge) => ['left', 'right'].includes(edge),
    },
    min: {
        type: Number,
        required: true,
    },
    max: {
        type: Number,
        required: true,
    },
    defaultWidth: {
        type: Number,
        required: true,
    },
    label: {
        type: String,
        required: true,
    },
});

const width = defineModel({ type: Number, required: true });

const KEY_STEP = 16;

function clamp(value) {
    return Math.round(Math.min(props.max, Math.max(props.min, value)));
}

function onPointerDown(event) {
    if (event.button !== 0) {
        return;
    }

    const handle = event.currentTarget;
    const startX = event.clientX;
    const startWidth = width.value;
    const direction = props.edge === 'right' ? 1 : -1;

    event.preventDefault();
    handle.setPointerCapture(event.pointerId);
    document.body.classList.add('is-resizing');

    const onMove = (move) => (width.value = clamp(startWidth + direction * (move.clientX - startX)));
    const onEnd = () => {
        handle.removeEventListener('pointermove', onMove);
        handle.removeEventListener('pointerup', onEnd);
        handle.removeEventListener('pointercancel', onEnd);
        document.body.classList.remove('is-resizing');
    };

    handle.addEventListener('pointermove', onMove);
    handle.addEventListener('pointerup', onEnd);
    handle.addEventListener('pointercancel', onEnd);
}

function onKeydown(event) {
    const steps = { ArrowLeft: -1, ArrowRight: 1 }[event.key];

    if (steps === undefined) {
        return;
    }

    event.preventDefault();
    width.value = clamp(width.value + (props.edge === 'right' ? steps : -steps) * KEY_STEP);
}
</script>

<template>
    <div
        class="panel-resizer"
        :class="`panel-resizer--${edge}`"
        role="separator"
        aria-orientation="vertical"
        tabindex="0"
        :aria-label="label"
        :title="label"
        :aria-valuemin="min"
        :aria-valuemax="max"
        :aria-valuenow="width"
        @pointerdown="onPointerDown"
        @dblclick="width = defaultWidth"
        @keydown="onKeydown"
    />
</template>

<style lang="scss" scoped>
.panel-resizer {
    position: absolute;
    top: 0;
    bottom: 0;
    z-index: 5;
    width: 8px;
    cursor: col-resize;
    touch-action: none;

    &--right {
        right: -4px;
    }

    &--left {
        left: -4px;
    }

    &::after {
        position: absolute;
        top: 0;
        bottom: 0;
        left: 3px;
        width: 2px;
        background: transparent;
        content: '';
        transition: background-color 0.15s;
    }

    &:hover::after,
    &:focus-visible::after,
    &:active::after {
        background: var(--color-accent);
    }

    &:focus-visible {
        outline: none;
    }
}
</style>
