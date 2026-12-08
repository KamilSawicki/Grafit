<script setup>
import { computed } from 'vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import { formatDateTime, t } from '@/i18n';
import { useNoteStore } from '@/stores/note';

const noteStore = useNoteStore();

const change = computed(() => noteStore.remoteChange);
const params = computed(() => ({
    author: change.value.authorName ?? t('note.remote_change.someone'),
    date: formatDateTime(change.value.updatedAt),
}));
</script>

<template>
    <div class="remote-change-banner" :class="{ 'remote-change-banner--conflict': change.conflict }" role="alert">
        <span class="remote-change-banner__text">
            {{ $t(change.conflict ? 'note.remote_change.conflict' : 'note.remote_change.reloaded', params) }}
        </span>
        <template v-if="change.conflict">
            <BaseButton variant="primary" @click="noteStore.acceptRemoteChange()">
                {{ $t('note.remote_change.load_remote') }}
            </BaseButton>
            <BaseButton @click="noteStore.keepLocalChanges()">{{ $t('note.remote_change.keep_local') }}</BaseButton>
        </template>
        <BaseButton v-else @click="noteStore.dismissRemoteChange()">{{ $t('note.remote_change.close') }}</BaseButton>
    </div>
</template>

<style lang="scss" scoped>
.remote-change-banner {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    padding: 8px 16px;
    border-bottom: 1px solid var(--color-divider);
    background: var(--color-bg-sunken);

    &--conflict {
        border-left: 3px solid var(--color-accent);
    }

    &__text {
        flex: 1;
        min-width: 0;
        font-size: 13px;
    }
}
</style>
