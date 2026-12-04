<script setup>
import { ref } from 'vue';
import api from '@/api/client';
import SetupStep from '@/components/setup/SetupStep.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import FormField from '@/components/ui/FormField.vue';
import { t } from '@/i18n';

const props = defineProps({
    state: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['back', 'next']);

const domain = ref(props.state.domain);
const error = ref('');
const warning = ref('');
const saving = ref(false);

async function save() {
    error.value = '';
    warning.value = '';
    saving.value = true;

    let verified;

    try {
        const { data } = await api.put('/setup/domain', { domain: domain.value.trim() });

        verified = data.verified;
    } catch (exception) {
        const violations = exception.response?.data?.violations ?? [];

        error.value = violations.length ? violations.map((violation) => violation.title).join(' ') : t('setup.error');

        return;
    } finally {
        saving.value = false;
    }

    if (verified) {
        emit('next');
    } else {
        warning.value = t('setup.domain.unverified', { domain: domain.value.trim().toLowerCase() });
    }
}
</script>

<template>
    <SetupStep
        :title="$t('setup.domain.title')"
        :description="$t('setup.domain.description')"
        :warning="warning"
        :error="error"
    >
        <form id="setup-domain" novalidate @submit.prevent="save">
            <FormField :label="$t('setup.domain.label', {}, 'fields')">
                <BaseInput
                    v-model="domain"
                    monospace
                    autocomplete="off"
                    autofocus
                    :placeholder="$t('setup.domain.placeholder', {}, 'fields')"
                />
            </FormField>
        </form>

        <template #actions>
            <BaseButton size="md" @click="emit('back')">{{ $t('setup.back') }}</BaseButton>
            <BaseButton v-if="warning" size="md" :disabled="saving" @click="emit('next')">
                {{ $t('setup.domain.ignore') }}
            </BaseButton>
            <BaseButton variant="primary" size="md" type="submit" form="setup-domain" :disabled="saving">
                {{ $t('setup.domain.save') }}
            </BaseButton>
        </template>
    </SetupStep>
</template>
