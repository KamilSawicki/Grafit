<script setup>
import { computed, ref } from 'vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CodeEditor from '@/components/ui/CodeEditor.vue';
import { useStylesStore } from '@/stores/styles';

const stylesStore = useStylesStore();

const draft = ref(stylesStore.appCss);
const isDirty = computed(() => draft.value !== stylesStore.appCss);

async function save() {
    await stylesStore.updateAppCss(draft.value);
}
</script>

<template>
    <div class="settings-page">
        <PageHeader :title="$t('settings.css.title')" :description="$t('settings.css.description')">
            <template #actions>
                <BaseButton :variant="isDirty ? 'primary' : 'outline'" size="md" :disabled="!isDirty" @click="save">
                    {{ $t('settings.css.save') }}
                </BaseButton>
            </template>
        </PageHeader>

        <CodeEditor
            class="system-css"
            language="css"
            :value="draft"
            :aria-label="$t('settings.css.title')"
            @input="draft = $event.target.value"
        />
    </div>
</template>

<style lang="scss" scoped>
.settings-page {
    display: flex;
    flex-direction: column;
    gap: 20px;
    max-width: 960px;
    padding: 32px 36px;
}

.system-css {
    min-height: 480px;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-md);
    background: var(--color-surface);
    color: var(--color-text);
    font-family: var(--font-mono);
    font-size: 12.5px;
    line-height: 1.6;
    --code-editor-padding: 12px 14px;
    --code-editor-resize: vertical;

    &:focus-within {
        border-color: var(--color-border-hover);
    }
}
</style>
