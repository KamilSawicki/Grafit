<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import SetupStep from '@/components/setup/SetupStep.vue';
import BaseButton from '@/components/ui/BaseButton.vue';

const APP_URL = '/app';

const seconds = ref(15);
let timer = null;

onMounted(() => {
    timer = setInterval(() => {
        seconds.value--;

        if (seconds.value === 0) {
            clearInterval(timer);
            window.location.assign(APP_URL);
        }
    }, 1000);
});

onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <SetupStep :title="$t('setup.done.title')" :description="$t('setup.done.description')">
        <p class="setup-done__countdown" role="status">{{ $t('setup.done.redirect', { seconds }) }}</p>

        <template #actions>
            <BaseButton variant="primary" size="md" :href="APP_URL">{{ $t('setup.done.open') }}</BaseButton>
        </template>
    </SetupStep>
</template>

<style lang="scss" scoped>
.setup-done__countdown {
    margin: 0;
    color: var(--color-text-secondary);
    font-size: 13px;
}
</style>
