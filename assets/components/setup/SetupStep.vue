<script setup>
defineProps({
    title: {
        type: String,
        required: true,
    },
    description: {
        type: String,
        required: true,
    },
    warning: {
        type: String,
        default: '',
    },
    error: {
        type: String,
        default: '',
    },
});
</script>

<template>
    <div class="setup-step">
        <div class="setup-step__heading">
            <h1 class="setup-step__title">{{ title }}</h1>
            <p class="setup-step__description">{{ description }}</p>
        </div>

        <slot />

        <p v-if="warning" class="setup-step__warning" role="status">{{ warning }}</p>
        <p v-if="error" class="setup-step__error" role="alert">{{ error }}</p>

        <div v-if="$slots.actions" class="setup-step__actions">
            <slot name="actions" />
        </div>
    </div>
</template>

<style lang="scss" scoped>
.setup-step {
    display: flex;
    flex-direction: column;
    gap: 18px;

    &__heading {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    &__title {
        margin: 0;
        font-size: 20px;
        font-weight: 600;
    }

    &__description {
        margin: 0;
        color: var(--color-text-muted);
        font-size: 13.5px;
    }

    &__warning {
        margin: 0;
        padding: 10px 12px;
        border: 1px solid var(--color-hidden-border);
        border-radius: var(--radius-md);
        background: var(--color-hidden-bg);
        color: var(--color-hidden-text);
        font-size: 13px;
    }

    &__error {
        margin: 0;
        color: var(--color-danger);
        font-size: 13px;
    }

    &__actions {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
    }
}
</style>
