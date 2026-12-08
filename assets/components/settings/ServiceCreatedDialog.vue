<script setup>
import { computed } from 'vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDialog from '@/components/ui/BaseDialog.vue';
import { useClipboard } from '@/composables/useClipboard';
import { t } from '@/i18n';

const props = defineProps({
    clientId: {
        type: String,
        required: true,
    },
    secret: {
        type: String,
        required: true,
    },
    serverUrl: {
        type: String,
        required: true,
    },
});

const emit = defineEmits(['close']);

const { copied, copy } = useClipboard();

const values = computed(() => [
    { label: t('services.server_url'), value: props.serverUrl },
    { label: t('services.created.client_id'), value: props.clientId },
    { label: t('services.created.secret'), value: props.secret },
]);
</script>

<template>
    <BaseDialog :title="$t('services.created.title')" :width="520" :dismissible="false" @close="emit('close')">
        <div class="service-created">
            <p class="service-created__message">{{ $t('services.created.message') }}</p>
            <dl class="service-created__values">
                <template v-for="item in values" :key="item.label">
                    <dt>{{ item.label }}</dt>
                    <dd>
                        <code>{{ item.value }}</code>
                        <BaseButton @click="copy(item.value)">
                            {{ copied === item.value ? $t('services.copied') : $t('services.copy') }}
                        </BaseButton>
                    </dd>
                </template>
            </dl>
        </div>

        <template #footer>
            <BaseButton variant="primary" size="md" @click="emit('close')">{{
                $t('services.created.close')
            }}</BaseButton>
        </template>
    </BaseDialog>
</template>

<style lang="scss" scoped>
.service-created {
    display: flex;
    flex-direction: column;
    gap: 14px;

    &__message {
        margin: 0;
        color: var(--color-text-secondary);
        font-size: 13.5px;
    }

    &__values {
        display: flex;
        flex-direction: column;
        gap: 6px;
        margin: 0;

        dt {
            color: var(--color-text-secondary);
            font-size: 12.5px;
            font-weight: 500;
        }

        dd {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0 0 6px;
        }

        code {
            flex: 1;
            min-width: 0;
            padding: 8px 10px;
            border-radius: var(--radius-md);
            background: var(--color-bg);
            font-family: var(--font-mono);
            font-size: 12.5px;
            overflow-wrap: anywhere;
        }
    }
}
</style>
