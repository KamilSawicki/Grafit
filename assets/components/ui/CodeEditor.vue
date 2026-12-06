<script setup>
import { computed, nextTick, useAttrs, useTemplateRef, watch } from 'vue';
import { highlightCss, highlightMarkdown } from '@/editor/highlight';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    value: {
        type: String,
        required: true,
    },
    language: {
        type: String,
        required: true,
        validator: (language) => ['markdown', 'css'].includes(language),
    },
});

const attrs = useAttrs();
const element = useTemplateRef('element');
const highlight = useTemplateRef('highlight');

const inputAttrs = computed(() =>
    Object.fromEntries(Object.entries(attrs).filter(([name]) => name !== 'class' && name !== 'style')),
);

const html = computed(
    () => (props.language === 'css' ? highlightCss(props.value) : highlightMarkdown(props.value)) + '\n',
);

function syncScroll() {
    highlight.value.scrollTop = element.value.scrollTop;
    highlight.value.scrollLeft = element.value.scrollLeft;
}

watch(
    () => props.value,
    () => nextTick(syncScroll),
);

function lineTops() {
    return new Map(
        [...highlight.value.querySelectorAll('[data-line]')].map((mark) => [Number(mark.dataset.line), mark.offsetTop]),
    );
}

defineExpose({ element, lineTops });
</script>

<template>
    <div class="code-editor" :class="attrs.class" :style="attrs.style">
        <!-- eslint-disable-next-line vue/no-v-html -->
        <pre ref="highlight" class="code-editor__highlight" aria-hidden="true" v-html="html" />
        <textarea
            ref="element"
            v-bind="inputAttrs"
            class="code-editor__input"
            :value="value"
            spellcheck="false"
            @scroll="syncScroll"
        />
    </div>
</template>

<style lang="scss" scoped>
.code-editor {
    position: relative;
    display: flex;
    flex-direction: column;
}

.code-editor__highlight,
.code-editor__input {
    box-sizing: border-box;
    width: 100%;
    margin: 0;
    padding: var(--code-editor-padding, 10px 12px);
    border: none;
    font: inherit;
    letter-spacing: inherit;
    tab-size: inherit;
    white-space: pre-wrap;
    overflow-wrap: break-word;
    word-break: normal;
    scrollbar-gutter: stable;
}

.code-editor__highlight {
    position: absolute;
    inset: 0;
    overflow: hidden;
    color: var(--color-text);
    pointer-events: none;

    :deep(.token-heading),
    :deep(.token-list),
    :deep(.token-selector) {
        color: var(--color-accent-strong);
    }

    :deep(.token-quote),
    :deep(.token-comment),
    :deep(.token-fence) {
        color: var(--color-text-muted);
    }

    :deep(.token-hidden) {
        background: var(--color-hidden-bg);
        color: var(--color-hidden-text);
    }

    :deep(.token-property) {
        color: var(--color-css-note);
    }

    :deep(.token-punctuation) {
        color: var(--color-text-faint);
    }

    :deep([class^='hljs-']) {
        font-style: normal;
        font-weight: inherit;
    }
}

.code-editor__input {
    position: relative;
    flex: 1;
    min-height: 0;
    overflow: auto;
    outline: none;
    background: transparent;
    color: transparent;
    caret-color: var(--color-text);
    resize: var(--code-editor-resize, none);

    &::selection {
        background: color-mix(in oklch, var(--color-accent-selection) 55%, transparent);
        color: transparent;
    }

    &::placeholder {
        color: var(--color-text-faint);
    }
}
</style>
