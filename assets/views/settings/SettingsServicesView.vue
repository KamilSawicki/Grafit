<script setup>
import { computed, ref } from 'vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import ServiceCreatedDialog from '@/components/settings/ServiceCreatedDialog.vue';
import ServiceFormDialog from '@/components/settings/ServiceFormDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import { useClipboard } from '@/composables/useClipboard';
import { t } from '@/i18n';
import { useServicesStore } from '@/stores/services';

const serverUrl = `${window.location.origin}/mcp`;

const servicesStore = useServicesStore();
const { copied, copy } = useClipboard();

const editedService = ref(undefined);
const createdService = ref(null);
const serviceToRevoke = ref(null);
const serviceToDelete = ref(null);

const revokeMessage = computed(() =>
    serviceToRevoke.value ? t('services.revoke.message', { name: serviceToRevoke.value.name }) : '',
);
const deleteMessage = computed(() =>
    serviceToDelete.value ? t('services.delete.message', { name: serviceToDelete.value.name }) : '',
);

async function revokeService() {
    const { id } = serviceToRevoke.value;

    serviceToRevoke.value = null;
    await servicesStore.revoke(id);
}

async function deleteService() {
    const { id } = serviceToDelete.value;

    serviceToDelete.value = null;
    await servicesStore.remove(id);
}
</script>

<template>
    <div class="settings-page">
        <PageHeader :title="$t('settings.services.title')" :description="$t('settings.services.description')">
            <template #actions>
                <BaseButton variant="primary" size="md" @click="editedService = null">
                    {{ $t('services.add') }}
                </BaseButton>
            </template>
        </PageHeader>

        <div class="server-url">
            <span class="server-url__label">{{ $t('services.server_url') }}</span>
            <code class="server-url__value">{{ serverUrl }}</code>
            <BaseButton @click="copy(serverUrl)">
                {{ copied === serverUrl ? $t('services.copied') : $t('services.copy') }}
            </BaseButton>
        </div>

        <p v-if="servicesStore.services.length === 0" class="services-empty">{{ $t('services.empty') }}</p>

        <table v-else class="services">
            <colgroup>
                <col class="services__col-name" />
                <col class="services__col-client-id" />
                <col />
                <col class="services__col-actions" />
            </colgroup>
            <thead>
                <tr>
                    <th>{{ $t('services.columns.name') }}</th>
                    <th>{{ $t('services.columns.client_id') }}</th>
                    <th>{{ $t('services.columns.redirect_uris') }}</th>
                    <th>
                        <span class="services__hidden-label">{{ $t('services.columns.actions') }}</span>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="service in servicesStore.services" :key="service.id">
                    <td class="services__name">{{ service.name }}</td>
                    <td>
                        <button type="button" class="services__client-id" @click="copy(service.id)">
                            {{ copied === service.id ? $t('services.copied') : service.id }}
                        </button>
                    </td>
                    <td class="services__mono">
                        <div v-for="uri in service.redirectUris" :key="uri">{{ uri }}</div>
                    </td>
                    <td>
                        <div class="services__actions">
                            <BaseButton @click="editedService = service">{{ $t('services.edit') }}</BaseButton>
                            <BaseButton @click="serviceToRevoke = service">
                                {{ $t('services.revoke.button') }}
                            </BaseButton>
                            <BaseButton class="services__delete" @click="serviceToDelete = service">
                                {{ $t('services.delete.button') }}
                            </BaseButton>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>

        <ServiceFormDialog
            v-if="editedService !== undefined"
            :service="editedService"
            @created="({ client, secret }) => (createdService = { clientId: client.id, secret })"
            @close="editedService = undefined"
        />

        <ServiceCreatedDialog
            v-if="createdService"
            :client-id="createdService.clientId"
            :secret="createdService.secret"
            :server-url="serverUrl"
            @close="createdService = null"
        />

        <ConfirmDialog
            v-if="serviceToRevoke"
            :title="$t('services.revoke.title')"
            :message="revokeMessage"
            :confirm-label="$t('services.revoke.confirm')"
            :cancel-label="$t('services.form.cancel')"
            @confirm="revokeService"
            @cancel="serviceToRevoke = null"
        />

        <ConfirmDialog
            v-if="serviceToDelete"
            :title="$t('services.delete.title')"
            :message="deleteMessage"
            :confirm-label="$t('services.delete.confirm')"
            :cancel-label="$t('services.form.cancel')"
            @confirm="deleteService"
            @cancel="serviceToDelete = null"
        />
    </div>
</template>

<style lang="scss" scoped>
.settings-page {
    display: flex;
    flex-direction: column;
    gap: 20px;
    max-width: 1080px;
    padding: 32px 36px;
}

.server-url {
    display: flex;
    align-items: center;
    gap: 10px;

    &__label {
        color: var(--color-text-secondary);
        font-size: 12.5px;
        font-weight: 500;
    }

    &__value {
        padding: 6px 10px;
        border-radius: var(--radius-md);
        background: var(--color-bg);
        font-family: var(--font-mono);
        font-size: 12.5px;
    }
}

.services-empty {
    margin: 0;
    padding: 24px;
    border: 1px dashed var(--color-divider);
    border-radius: 10px;
    color: var(--color-text-muted);
    font-size: 13.5px;
    text-align: center;
}

.services {
    width: 100%;
    overflow: hidden;
    border: 1px solid var(--color-divider);
    border-radius: 10px;
    border-collapse: separate;
    border-spacing: 0;
    table-layout: fixed;

    &__col-name {
        width: 180px;
    }

    &__col-client-id {
        width: 290px;
    }

    &__col-actions {
        width: 280px;
    }

    th,
    td {
        padding: 12px 16px;
        border-bottom: 1px solid var(--color-divider);
        text-align: left;
        vertical-align: middle;
    }

    tbody tr:last-child td {
        border-bottom: none;
    }

    th {
        padding-top: 10px;
        padding-bottom: 10px;
        background: var(--color-bg);
        color: var(--color-text-muted);
        font-size: 11.5px;
        font-weight: 600;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }

    &__hidden-label {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
        white-space: nowrap;
    }

    &__name {
        overflow: hidden;
        font-size: 13.5px;
        font-weight: 500;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    &__client-id {
        padding: 0;
        border: none;
        background: none;
        color: var(--color-text-secondary);
        font-family: var(--font-mono);
        font-size: 12.5px;
        cursor: copy;
    }

    &__mono {
        color: var(--color-text-secondary);
        font-family: var(--font-mono);
        font-size: 12.5px;
        overflow-wrap: anywhere;
    }

    &__actions {
        display: flex;
        justify-content: flex-end;
        gap: 6px;
    }

    &__delete {
        color: var(--color-danger);

        &:hover {
            border-color: var(--color-danger);
            color: var(--color-danger);
        }
    }
}
</style>
