<script setup>
import { ref } from 'vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import FormField from '@/components/ui/FormField.vue';
import { t } from '@/i18n';
import { useUserStore } from '@/stores/user';

const userStore = useUserStore();

const form = ref({ currentPassword: '', newPassword: '', newPasswordRepeat: '' });
const error = ref('');
const saved = ref(false);
const saving = ref(false);

function validate() {
    const { currentPassword, newPassword, newPasswordRepeat } = form.value;

    if (!currentPassword || !newPassword) {
        return t('settings.password.errors.required');
    }
    if (newPassword !== newPasswordRepeat) {
        return t('settings.password.errors.mismatch');
    }

    return '';
}

async function save() {
    saved.value = false;
    error.value = validate();

    if (error.value) {
        return;
    }

    saving.value = true;

    try {
        await userStore.changePassword(form.value.currentPassword, form.value.newPassword);
    } catch (exception) {
        const violations = exception.response?.data?.violations ?? [];

        error.value = violations.length
            ? violations.map((violation) => violation.title).join(' ')
            : t('settings.password.errors.failed');

        return;
    } finally {
        saving.value = false;
    }

    form.value = { currentPassword: '', newPassword: '', newPasswordRepeat: '' };
    saved.value = true;
}
</script>

<template>
    <div class="settings-page">
        <PageHeader :title="$t('settings.password.title')" :description="$t('settings.password.description')" />

        <form class="password-form" novalidate @submit.prevent="save">
            <FormField :label="$t('user.password.current_label', {}, 'fields')">
                <BaseInput v-model="form.currentPassword" type="password" autocomplete="current-password" />
            </FormField>
            <FormField :label="$t('user.password.new_label', {}, 'fields')">
                <BaseInput v-model="form.newPassword" type="password" autocomplete="new-password" />
            </FormField>
            <FormField :label="$t('user.password_repeat.label', {}, 'fields')">
                <BaseInput v-model="form.newPasswordRepeat" type="password" autocomplete="new-password" />
            </FormField>

            <p v-if="error" class="password-form__error" role="alert">{{ error }}</p>
            <p v-if="saved" class="password-form__saved" role="status">{{ $t('settings.password.saved') }}</p>

            <div>
                <BaseButton variant="primary" size="md" type="submit" :disabled="saving">
                    {{ $t('settings.password.save') }}
                </BaseButton>
            </div>
        </form>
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

.password-form {
    display: flex;
    flex-direction: column;
    gap: 14px;
    max-width: 360px;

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
}
</style>
