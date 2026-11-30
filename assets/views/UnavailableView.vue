<script setup>
import BaseButton from '@/components/ui/BaseButton.vue';
import BrandLogo from '@/components/ui/BrandLogo.vue';

function retry() {
    window.location.reload();
}
</script>

<template>
    <main class="unavailable">
        <BrandLogo />
        <h1 class="unavailable__title">{{ $t('unavailable.title') }}</h1>
        <p class="unavailable__message">{{ $t('unavailable.message') }}</p>
        <BaseButton variant="primary" size="md" @click="retry">{{ $t('unavailable.retry') }}</BaseButton>
    </main>
</template>

<style lang="scss" scoped>
.unavailable {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    min-height: 100vh;
    padding: 24px 16px;
    text-align: center;

    &__title {
        margin: 12px 0 0;
        font-size: 20px;
    }

    &__message {
        margin: 0 0 8px;
        color: var(--color-text-muted);
    }
}
</style>
