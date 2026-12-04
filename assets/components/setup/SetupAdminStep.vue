<script setup>
import { ref } from 'vue';
import api from '@/api/client';
import SetupStep from '@/components/setup/SetupStep.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import FormField from '@/components/ui/FormField.vue';
import { t } from '@/i18n';

const emit = defineEmits(['back', 'next']);

const form = ref({ name: '', login: '', password: '', passwordRepeat: '' });
const error = ref('');
const saving = ref(false);

function validate() {
    const { name, login, password, passwordRepeat } = form.value;

    if (!name.trim() || !login.trim()) {
        return t('users.form.errors.required');
    }
    if (!password) {
        return t('users.form.errors.password_required');
    }
    if (password !== passwordRepeat) {
        return t('users.form.errors.password_mismatch');
    }

    return '';
}

async function save() {
    error.value = validate();

    if (error.value) {
        return;
    }

    saving.value = true;

    try {
        await api.post('/setup/admin', {
            name: form.value.name.trim(),
            login: form.value.login.trim(),
            password: form.value.password,
        });
    } catch (exception) {
        const violations = exception.response?.data?.violations ?? [];

        error.value = violations.length ? violations.map((violation) => violation.title).join(' ') : t('setup.error');

        return;
    } finally {
        saving.value = false;
    }

    emit('next');
}
</script>

<template>
    <SetupStep :title="$t('setup.admin.title')" :description="$t('setup.admin.description')" :error="error">
        <form id="setup-admin" class="setup-admin" novalidate @submit.prevent="save">
            <FormField :label="$t('user.name.label', {}, 'fields')">
                <BaseInput v-model="form.name" autocomplete="name" autofocus />
            </FormField>
            <FormField :label="$t('user.login.label', {}, 'fields')">
                <BaseInput v-model="form.login" monospace autocomplete="username" />
            </FormField>
            <div class="setup-admin__passwords">
                <FormField :label="$t('user.password.label', {}, 'fields')">
                    <BaseInput v-model="form.password" type="password" autocomplete="new-password" />
                </FormField>
                <FormField :label="$t('user.password_repeat.label', {}, 'fields')">
                    <BaseInput v-model="form.passwordRepeat" type="password" autocomplete="new-password" />
                </FormField>
            </div>
        </form>

        <template #actions>
            <BaseButton size="md" @click="emit('back')">{{ $t('setup.back') }}</BaseButton>
            <BaseButton variant="primary" size="md" type="submit" form="setup-admin" :disabled="saving">
                {{ $t('setup.admin.save') }}
            </BaseButton>
        </template>
    </SetupStep>
</template>

<style lang="scss" scoped>
.setup-admin {
    display: flex;
    flex-direction: column;
    gap: 14px;

    &__passwords {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }
}
</style>
