<script setup>
import { computed, ref, watch } from 'vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import FormField from '@/components/ui/FormField.vue';
import { t } from '@/i18n';
import { useAssistantStore } from '@/stores/assistant';

const props = defineProps({
    scope: {
        type: String,
        required: true,
        validator: (scope) => ['own', 'system'].includes(scope),
    },
});

const assistant = useAssistantStore();

const current = computed(() => assistant.keys[props.scope]);
const form = ref({ provider: '', model: '', apiKey: '' });
const status = ref(null);
const error = ref('');
const saving = ref(false);

const provider = computed(() => assistant.keys.providers.find((item) => item.id === form.value.provider) ?? null);
const keepsKey = computed(() => current.value !== null && current.value.provider === form.value.provider);
const listId = `ai-models-${props.scope}`;

function reset() {
    const fallback = assistant.keys.providers[0];

    form.value = {
        provider: current.value?.provider ?? fallback?.id ?? '',
        model: current.value?.model ?? fallback?.defaultModel ?? '',
        apiKey: '',
    };
}

watch(() => [current.value, assistant.keys.providers], reset, { immediate: true });

function changeProvider(id) {
    form.value.provider = id;
    form.value.model =
        id === current.value?.provider ? current.value.model : (provider.value?.defaultModel ?? form.value.model);
}

async function save() {
    status.value = null;
    error.value = '';

    const apiKey = form.value.apiKey.trim();

    if (!apiKey && !keepsKey.value) {
        error.value = t('settings.ai.errors.api_key_required');

        return;
    }

    saving.value = true;

    try {
        await assistant.saveKey(props.scope, {
            provider: form.value.provider,
            model: form.value.model.trim(),
            apiKey: apiKey || null,
        });
        status.value = 'saved';
    } catch (exception) {
        const violations = exception.response?.data?.violations ?? [];

        error.value = violations.length
            ? violations.map((violation) => violation.title).join(' ')
            : t('settings.ai.errors.failed');
    } finally {
        saving.value = false;
    }
}

async function remove() {
    status.value = null;
    error.value = '';

    try {
        await assistant.removeKey(props.scope);
        status.value = 'removed';
    } catch {
        error.value = t('settings.ai.errors.failed');
    }
}
</script>

<template>
    <form class="ai-key" novalidate @submit.prevent="save">
        <p class="ai-key__status">
            <template v-if="current">
                {{
                    $t('settings.ai.status.saved', {
                        provider: assistant.providerLabel(current.provider),
                        hint: current.hint,
                        model: current.model,
                    })
                }}
            </template>
            <template v-else>{{ $t('settings.ai.status.none') }}</template>
        </p>

        <div class="ai-key__row">
            <FormField :label="$t('ai_key.provider.label', {}, 'fields')">
                <select class="ai-key__select" :value="form.provider" @change="changeProvider($event.target.value)">
                    <option v-for="item in assistant.keys.providers" :key="item.id" :value="item.id">
                        {{ item.label }}
                    </option>
                </select>
            </FormField>
            <FormField :label="$t('ai_key.model.label', {}, 'fields')">
                <BaseInput v-model="form.model" monospace :list="listId" autocomplete="off" spellcheck="false" />
                <datalist :id="listId">
                    <option v-for="model in provider?.models ?? []" :key="model" :value="model" />
                </datalist>
            </FormField>
        </div>

        <FormField :label="$t('ai_key.api_key.label', {}, 'fields')">
            <BaseInput
                v-model="form.apiKey"
                type="password"
                monospace
                autocomplete="off"
                :placeholder="
                    keepsKey
                        ? $t('ai_key.api_key.keep_placeholder', { hint: current.hint }, 'fields')
                        : $t('ai_key.api_key.placeholder', {}, 'fields')
                "
            />
        </FormField>

        <p v-if="error" class="ai-key__error" role="alert">{{ error }}</p>
        <p v-if="status" class="ai-key__saved" role="status">{{ $t(`settings.ai.${status}`) }}</p>

        <div class="ai-key__actions">
            <BaseButton variant="primary" size="md" type="submit" :disabled="saving">
                {{ $t('settings.ai.save') }}
            </BaseButton>
            <BaseButton v-if="current" variant="danger" size="md" :disabled="saving" @click="remove">
                {{ $t('settings.ai.remove') }}
            </BaseButton>
        </div>
    </form>
</template>

<style lang="scss" scoped>
.ai-key {
    display: flex;
    flex-direction: column;
    gap: 14px;
    max-width: 520px;

    &__status {
        margin: 0;
        color: var(--color-text-secondary);
        font-size: 13px;
    }

    &__row {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr);
        gap: 12px;
    }

    &__select {
        height: 36px;
        padding: 0 8px;
        border: 1px solid var(--color-border);
        border-radius: var(--radius-sm);
        background: var(--color-surface);
        color: var(--color-text);
        font: inherit;
        font-size: 13px;
        cursor: pointer;

        &:hover {
            border-color: var(--color-border-hover);
        }
    }

    &__error {
        margin: 0;
        color: var(--color-danger);
        font-size: 13px;
    }

    &__saved {
        margin: 0;
        color: var(--color-accent-strong);
        font-size: 13px;
    }

    &__actions {
        display: flex;
        gap: 8px;
    }
}
</style>
