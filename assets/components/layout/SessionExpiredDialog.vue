<script setup>
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDialog from '@/components/ui/BaseDialog.vue';
import { useNoteStore } from '@/stores/note';

const noteStore = useNoteStore();

function signInHere() {
    window.location.reload();
}

function signInInNewTab() {
    window.open('/login', '_blank');
}
</script>

<template>
    <BaseDialog :title="$t('session.expired.title')" :dismissible="false">
        <p class="session-expired__message">{{ $t('session.expired.message') }}</p>
        <p v-if="noteStore.isDirty" class="session-expired__message session-expired__message--warning">
            {{ $t('session.expired.unsaved') }}
        </p>
        <template #footer>
            <BaseButton size="md" @click="signInInNewTab">{{ $t('session.expired.sign_in_new_tab') }}</BaseButton>
            <BaseButton variant="primary" size="md" autofocus @click="signInHere">
                {{ $t('session.expired.sign_in') }}
            </BaseButton>
        </template>
    </BaseDialog>
</template>

<style lang="scss" scoped>
.session-expired__message {
    margin: 0;
    color: var(--color-text-secondary);
    font-size: 13.5px;
    line-height: 1.5;

    &--warning {
        color: var(--color-danger);
    }
}
</style>
