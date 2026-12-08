<script setup>
import { computed, ref } from 'vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDialog from '@/components/ui/BaseDialog.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import FormField from '@/components/ui/FormField.vue';
import { t } from '@/i18n';
import { useServicesStore } from '@/stores/services';

const SUGGESTED_REDIRECT_URIS = ['https://claude.ai/api/mcp/auth_callback', 'http://127.0.0.1/callback'];

const props = defineProps({
    service: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close', 'created']);

const servicesStore = useServicesStore();

const isNew = computed(() => props.service === null);
const form = ref({
    name: props.service?.name ?? '',
    redirectUris: (props.service?.redirectUris ?? SUGGESTED_REDIRECT_URIS).join('\n'),
});
const error = ref('');

const redirectUris = computed(() =>
    form.value.redirectUris
        .split('\n')
        .map((uri) => uri.trim())
        .filter(Boolean),
);

async function save() {
    if (!form.value.name.trim() || redirectUris.value.length === 0) {
        error.value = t('services.form.errors.required');

        return;
    }

    const data = { name: form.value.name.trim(), redirectUris: redirectUris.value };

    try {
        if (isNew.value) {
            emit('created', await servicesStore.create(data));
        } else {
            await servicesStore.update(props.service.id, data);
        }
    } catch (exception) {
        const violations = exception.response?.data?.violations ?? [];

        error.value = violations.length
            ? violations.map((violation) => violation.title).join(' ')
            : t('services.form.errors.save_failed');

        return;
    }

    emit('close');
}
</script>

<template>
    <BaseDialog
        :title="isNew ? $t('services.form.title_new') : $t('services.form.title_edit')"
        :width="520"
        @close="emit('close')"
    >
        <form id="service-form" class="service-form" novalidate @submit.prevent="save">
            <FormField :label="$t('oauth_client.name.label', {}, 'fields')">
                <BaseInput
                    v-model="form.name"
                    autocomplete="off"
                    autofocus
                    :placeholder="$t('oauth_client.name.placeholder', {}, 'fields')"
                />
            </FormField>
            <FormField :label="$t('oauth_client.redirect_uris.label', {}, 'fields')">
                <textarea v-model="form.redirectUris" class="service-form__uris" rows="3" spellcheck="false"></textarea>
                <span class="service-form__hint">{{ $t('services.form.redirect_uris_hint') }}</span>
            </FormField>
            <p v-if="error" class="service-form__error" role="alert">{{ error }}</p>
        </form>

        <template #footer>
            <BaseButton size="md" @click="emit('close')">{{ $t('services.form.cancel') }}</BaseButton>
            <BaseButton variant="primary" size="md" type="submit" form="service-form">
                {{ $t('services.form.save') }}
            </BaseButton>
        </template>
    </BaseDialog>
</template>

<style lang="scss" scoped>
.service-form {
    display: flex;
    flex-direction: column;
    gap: 14px;

    &__uris {
        width: 100%;
        padding: 9px 12px;
        border: 1px solid var(--color-border-strong);
        border-radius: var(--radius-md);
        outline: none;
        background: var(--color-surface);
        color: var(--color-text);
        font-family: var(--font-mono);
        font-size: 13px;
        resize: vertical;

        &:focus {
            border-color: var(--color-accent);
        }
    }

    &__hint {
        color: var(--color-text-muted);
        font-size: 12px;
    }

    &__error {
        margin: 0;
        color: var(--color-danger);
        font-size: 13px;
    }
}
</style>
