<script setup>
import { computed } from 'vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import FormField from '@/components/ui/FormField.vue';
import SegmentedControl from '@/components/ui/SegmentedControl.vue';
import { THEMES, useTheme } from '@/composables/useTheme';
import { t } from '@/i18n';

const { theme, setTheme } = useTheme();

const options = computed(() => THEMES.map((value) => ({ value, label: t(`settings.appearance.themes.${value}`) })));
</script>

<template>
    <div class="settings-page">
        <PageHeader :title="$t('settings.appearance.title')" :description="$t('settings.appearance.description')" />

        <FormField :label="$t('appearance.theme.label', {}, 'fields')" class="appearance">
            <SegmentedControl
                :model-value="theme"
                :options="options"
                class="appearance__themes"
                @update:model-value="setTheme"
            />
        </FormField>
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

.appearance {
    max-width: 360px;

    &__themes {
        :deep(.segmented__option) {
            flex: 1;
            height: 30px;
            font-size: 12.5px;
        }
    }
}
</style>
