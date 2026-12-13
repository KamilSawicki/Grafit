<script setup>
import PageHeader from '@/components/layout/PageHeader.vue';
import AiKeyForm from '@/components/settings/AiKeyForm.vue';
import { useAssistantStore } from '@/stores/assistant';
import { useUserStore } from '@/stores/user';

const assistant = useAssistantStore();
const userStore = useUserStore();
</script>

<template>
    <div class="settings-page">
        <PageHeader :title="$t('settings.ai.title')" :description="$t('settings.ai.description')" />

        <section class="ai-settings__section">
            <h2 class="ai-settings__title">{{ $t('settings.ai.own.title') }}</h2>
            <p class="ai-settings__description">{{ $t('settings.ai.own.description') }}</p>
            <AiKeyForm scope="own" />
        </section>

        <section class="ai-settings__section">
            <h2 class="ai-settings__title">{{ $t('settings.ai.system.title') }}</h2>
            <p class="ai-settings__description">{{ $t('settings.ai.system.description') }}</p>
            <AiKeyForm v-if="userStore.user.isAdmin" scope="system" />
            <p v-else class="ai-settings__status">
                <template v-if="assistant.keys.system">
                    {{
                        $t('settings.ai.status.system', {
                            provider: assistant.providerLabel(assistant.keys.system.provider),
                            model: assistant.keys.system.model,
                        })
                    }}
                </template>
                <template v-else>{{ $t('settings.ai.status.none') }}</template>
            </p>
        </section>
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

.ai-settings {
    &__section {
        display: flex;
        flex-direction: column;
        gap: 10px;
        padding-top: 20px;
        border-top: 1px solid var(--color-border-subtle);
    }

    &__title {
        margin: 0;
        font-size: 15px;
        font-weight: 600;
    }

    &__description,
    &__status {
        margin: 0 0 4px;
        color: var(--color-text-muted);
        font-size: 13px;
    }
}
</style>
