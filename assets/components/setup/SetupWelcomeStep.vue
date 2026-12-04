<script setup>
import { computed, ref } from 'vue';
import api from '@/api/client';
import SetupStep from '@/components/setup/SetupStep.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormField from '@/components/ui/FormField.vue';
import SegmentedControl from '@/components/ui/SegmentedControl.vue';
import { t } from '@/i18n';

const props = defineProps({
    state: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['next']);

const error = ref('');
const saving = ref(false);

const languageOptions = computed(() =>
    props.state.languages.map((language) => ({ value: language.code, label: language.name })),
);

async function saveLanguage(language) {
    error.value = '';
    saving.value = true;

    try {
        await api.put('/setup/language', { language });

        return true;
    } catch {
        error.value = t('setup.error');

        return false;
    } finally {
        saving.value = false;
    }
}

async function changeLanguage(language) {
    if (language !== props.state.language && (await saveLanguage(language))) {
        window.location.reload();
    }
}

async function next() {
    if (await saveLanguage(props.state.language)) {
        emit('next');
    }
}
</script>

<template>
    <SetupStep :title="$t('setup.welcome.title')" :description="$t('setup.welcome.description')" :error="error">
        <FormField :label="$t('setup.language.label', {}, 'fields')">
            <SegmentedControl
                :model-value="state.language"
                :options="languageOptions"
                class="setup-languages"
                @update:model-value="changeLanguage"
            />
        </FormField>

        <template #actions>
            <BaseButton variant="primary" size="md" :disabled="saving" @click="next">
                {{ $t('setup.next') }}
            </BaseButton>
        </template>
    </SetupStep>
</template>

<style lang="scss" scoped>
.setup-languages {
    :deep(.segmented__option) {
        flex: 1;
        height: 30px;
        font-size: 12.5px;
    }
}
</style>
