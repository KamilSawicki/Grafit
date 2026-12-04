<script setup>
import { onMounted, ref } from 'vue';
import api from '@/api/client';
import SetupAdminStep from '@/components/setup/SetupAdminStep.vue';
import SetupDomainStep from '@/components/setup/SetupDomainStep.vue';
import SetupDoneStep from '@/components/setup/SetupDoneStep.vue';
import SetupWelcomeStep from '@/components/setup/SetupWelcomeStep.vue';
import BrandLogo from '@/components/ui/BrandLogo.vue';

const STEPS = [SetupWelcomeStep, SetupDomainStep, SetupAdminStep];

const state = ref(null);
const failed = ref(false);
const step = ref(0);
const done = ref(false);

onMounted(async () => {
    try {
        const { data } = await api.get('/setup');

        state.value = data;
    } catch (error) {
        console.error(error);
        failed.value = true;
    }
});

function next() {
    if (step.value === STEPS.length - 1) {
        done.value = true;
    } else {
        step.value++;
    }
}
</script>

<template>
    <main class="setup">
        <div class="setup__container">
            <BrandLogo />

            <div class="setup__card">
                <p v-if="failed" class="setup__error" role="alert">{{ $t('setup.unavailable') }}</p>
                <SetupDoneStep v-else-if="done" />
                <template v-else-if="state">
                    <p class="setup__progress">{{ $t('setup.step', { current: step + 1, total: STEPS.length }) }}</p>
                    <component :is="STEPS[step]" :state="state" @back="step--" @next="next" />
                </template>
            </div>
        </div>
    </main>
</template>

<style lang="scss" scoped>
.setup {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 100vh;
    padding: 24px;
    background: var(--color-bg-sunken);

    &__container {
        display: flex;
        flex-direction: column;
        gap: 28px;
        width: 100%;
        max-width: 440px;
    }

    &__card {
        display: flex;
        flex-direction: column;
        gap: 14px;
        padding: 28px;
        border: 1px solid var(--color-border-subtle);
        border-radius: var(--radius-lg);
        background: var(--color-surface);
    }

    &__progress {
        margin: 0;
        color: var(--color-text-muted);
        font-size: 11.5px;
        font-weight: 600;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }

    &__error {
        margin: 0;
        color: var(--color-danger);
        font-size: 13px;
    }
}
</style>
