<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import api from '@/api/client';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDialog from '@/components/ui/BaseDialog.vue';
import FormField from '@/components/ui/FormField.vue';
import LinkIcon from '@/components/ui/icons/LinkIcon.vue';
import SegmentedControl from '@/components/ui/SegmentedControl.vue';
import { formatDateTime, t } from '@/i18n';
import { useNoteStore } from '@/stores/note';

const EXPIRY_OPTIONS = ['1', '7', '30', 'never'];

const emit = defineEmits(['close']);

const noteStore = useNoteStore();
const noteId = noteStore.note.id;
const shares = ref([]);
const isLoading = ref(true);
const isCreating = ref(false);
const error = ref(null);
const copied = ref(null);
const mode = ref('full');
const expiry = ref('7');
const pinVersion = ref(false);
const censoring = ref('hidden');
let copiedTimer = null;

const censorings = computed(() => [
    { value: 'hidden', label: t('share.censoring.hidden'), hint: t('share.censoring.hidden_hint') },
    { value: 'visible', label: t('share.censoring.visible'), hint: t('share.censoring.visible_hint') },
]);

const modes = computed(() => [
    { value: 'full', label: t('share.modes.full') },
    { value: 'anonymous', label: t('share.modes.anonymous') },
]);

const links = computed(() => [
    { format: 'page', label: t('share.links.page') },
    { format: 'pdf', label: t('share.links.pdf') },
    { format: 'md', label: t('share.links.md') },
]);

async function load() {
    try {
        const { data } = await api.get(`/note/${noteId}/shares`);
        shares.value = data;
    } catch {
        error.value = t('share.errors.load');
    } finally {
        isLoading.value = false;
    }
}

async function create() {
    isCreating.value = true;
    error.value = null;

    try {
        const { data } = await api.post(`/note/${noteId}/shares`, {
            mode: mode.value,
            expiresInDays: expiry.value === 'never' ? null : Number(expiry.value),
            pinVersion: pinVersion.value,
            censored: censoring.value === 'hidden',
        });
        shares.value = [data, ...shares.value];
    } catch {
        error.value = t('share.errors.create');
    } finally {
        isCreating.value = false;
    }
}

async function revoke(share) {
    error.value = null;

    try {
        await api.delete(`/note/${noteId}/shares/${share.id}`);
        shares.value = shares.value.filter((candidate) => candidate.id !== share.id);
    } catch {
        error.value = t('share.errors.revoke');
    }
}

async function copy(share, format) {
    try {
        await navigator.clipboard.writeText(share.urls[format]);
        copied.value = `${share.id}:${format}`;
        clearTimeout(copiedTimer);
        copiedTimer = setTimeout(() => (copied.value = null), 2000);
    } catch {
        error.value = t('share.errors.copy');
    }
}

onMounted(load);
onUnmounted(() => clearTimeout(copiedTimer));
</script>

<template>
    <BaseDialog :title="$t('share.title')" :width="560" @close="emit('close')">
        <div class="share__censorings" role="radiogroup" :aria-label="$t('share.censoring.label', {}, 'fields')">
            <label
                v-for="option in censorings"
                :key="option.value"
                class="share__censoring"
                :class="{
                    'share__censoring--active': censoring === option.value,
                    'share__censoring--danger': option.value === 'visible',
                }"
            >
                <input v-model="censoring" class="share__censoring-input" type="radio" :value="option.value" />
                <span class="share__censoring-label">{{ option.label }}</span>
                <span class="share__censoring-hint">{{ option.hint }}</span>
            </label>
        </div>

        <p class="share__description">{{ $t('share.description') }}</p>
        <p v-if="noteStore.isDirty" class="share__warning">{{ $t('share.unsaved') }}</p>

        <form class="share__form" @submit.prevent="create">
            <FormField :label="$t('share.mode.label', {}, 'fields')">
                <SegmentedControl v-model="mode" :options="modes" />
            </FormField>
            <FormField :label="$t('share.expiry.label', {}, 'fields')">
                <select v-model="expiry" class="share__select">
                    <option v-for="option in EXPIRY_OPTIONS" :key="option" :value="option">
                        {{ $t(`share.expiry.${option === 'never' ? 'never' : 'days'}`, { count: Number(option) }) }}
                    </option>
                </select>
            </FormField>
            <p class="share__hint">
                {{ mode === 'anonymous' ? $t('share.modes.anonymous_hint') : $t('share.modes.full_hint') }}
            </p>
            <label class="share__checkbox">
                <input v-model="pinVersion" type="checkbox" />
                {{ $t('share.pin.label', {}, 'fields') }}
            </label>
            <BaseButton class="share__submit" type="submit" variant="primary" size="md" :disabled="isCreating">
                <LinkIcon />
                {{ $t('share.create') }}
            </BaseButton>
        </form>

        <p v-if="error" class="share__error" role="alert">{{ error }}</p>

        <section class="share__list">
            <h3 class="share__list-title">{{ $t('share.active') }}</h3>
            <p v-if="isLoading" class="share__empty">{{ $t('share.loading') }}</p>
            <p v-else-if="shares.length === 0" class="share__empty">{{ $t('share.empty') }}</p>
            <ul v-else class="share__items">
                <li
                    v-for="share in shares"
                    :key="share.id"
                    class="share__item"
                    :class="{ 'share__item--sensitive': !share.censored }"
                >
                    <div class="share__meta">
                        <span class="share__mode">{{ $t(`share.modes.${share.mode}`) }}</span>
                        <span v-if="share.pinned" class="share__badge">{{ $t('share.pinned') }}</span>
                        <span v-if="!share.censored" class="share__badge share__badge--danger">
                            {{ $t('share.censoring.visible') }}
                        </span>
                        <span class="share__expiry">
                            {{
                                share.expiresAt
                                    ? $t('share.expires', { date: formatDateTime(share.expiresAt) })
                                    : $t('share.no_expiry')
                            }}
                        </span>
                    </div>
                    <a class="share__url" :href="share.urls.page" target="_blank" rel="noopener">
                        {{ share.urls.page }}
                    </a>
                    <div class="share__actions">
                        <div class="share__copy">
                            <button
                                v-for="link in links"
                                :key="link.format"
                                type="button"
                                class="share__copy-button"
                                :title="share.urls[link.format]"
                                @click="copy(share, link.format)"
                            >
                                {{ copied === `${share.id}:${link.format}` ? $t('share.copied') : link.label }}
                            </button>
                        </div>
                        <BaseButton variant="ghost" :href="share.urls.page" target="_blank" rel="noopener">
                            {{ $t('share.open') }}
                        </BaseButton>
                        <BaseButton class="share__revoke" variant="ghost" @click="revoke(share)">
                            {{ $t('share.revoke') }}
                        </BaseButton>
                    </div>
                </li>
            </ul>
        </section>

        <template #footer>
            <BaseButton size="md" @click="emit('close')">{{ $t('share.close') }}</BaseButton>
        </template>
    </BaseDialog>
</template>

<style lang="scss" scoped>
.share {
    &__censorings {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }

    &__censoring {
        position: relative;
        display: flex;
        flex-direction: column;
        gap: 2px;
        padding: 10px 12px;
        border: 1px solid var(--color-border);
        border-radius: var(--radius-md);
        background: var(--color-surface);
        cursor: pointer;

        &:hover {
            border-color: var(--color-border-hover);
        }

        &:has(:focus-visible) {
            outline: 2px solid var(--color-accent);
            outline-offset: 1px;
        }

        &--active,
        &--active:hover {
            border-color: var(--color-accent);
            background: var(--color-accent-soft);
        }

        &--danger#{&}--active {
            border-color: var(--color-danger);
            background: var(--color-danger-bg);
        }
    }

    &__censoring-input {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }

    &__censoring-label {
        font-size: 13.5px;
        font-weight: 600;
    }

    &__censoring-hint {
        color: var(--color-text-muted);
        font-size: 12px;
        line-height: 1.4;
    }

    &__description,
    &__hint,
    &__empty {
        margin: 0;
        color: var(--color-text-secondary);
        font-size: 13px;
        line-height: 1.5;
    }

    &__hint,
    &__empty {
        color: var(--color-text-muted);
        font-size: 12.5px;
    }

    &__warning,
    &__error {
        margin: 0;
        padding: 8px 10px;
        border-radius: var(--radius-sm);
        background: var(--color-danger-bg);
        color: var(--color-danger);
        font-size: 12.5px;
    }

    &__form {
        display: grid;
        grid-template-columns: auto 1fr;
        align-items: end;
        gap: 12px 16px;
        padding: 14px;
        border: 1px solid var(--color-border-subtle);
        border-radius: var(--radius-md);
        background: var(--color-bg-sunken);
    }

    &__select {
        height: 32px;
        padding: 0 8px;
        border: 1px solid var(--color-border);
        border-radius: var(--radius-sm);
        background: var(--color-surface);
        color: var(--color-text-control);
    }

    &__checkbox {
        display: flex;
        align-items: center;
        gap: 8px;
        color: var(--color-text-secondary);
        font-size: 13px;
    }

    &__hint,
    &__checkbox {
        grid-column: 1 / -1;
    }

    &__submit {
        grid-column: 1 / -1;
        justify-self: end;
    }

    &__list {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    &__list-title {
        margin: 4px 0 0;
        color: var(--color-text-muted);
        font-size: 11.5px;
        font-weight: 600;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }

    &__items {
        display: flex;
        flex-direction: column;
        gap: 8px;
        max-height: 300px;
        margin: 0;
        padding: 0;
        overflow: auto;
        list-style: none;
    }

    &__item {
        display: flex;
        flex-direction: column;
        gap: 8px;
        padding: 10px 12px;
        border: 1px solid var(--color-border-subtle);
        border-left: 3px solid var(--color-accent);
        border-radius: var(--radius-md);

        &--sensitive {
            border-left-color: var(--color-danger);
        }
    }

    &__meta {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
        font-size: 13px;
    }

    &__mode {
        font-weight: 600;
    }

    &__badge {
        padding: 1px 8px;
        border-radius: var(--radius-pill);
        background: var(--color-accent-soft);
        color: var(--color-accent-strong);
        font-size: 11.5px;

        &--danger {
            background: var(--color-danger-bg);
            color: var(--color-danger);
        }
    }

    &__expiry {
        margin-left: auto;
        color: var(--color-text-muted);
        font-size: 12.5px;
    }

    &__url {
        overflow: hidden;
        padding: 6px 8px;
        border-radius: var(--radius-sm);
        background: var(--color-bg-sunken);
        color: var(--color-text-secondary);
        font-family: var(--font-mono);
        font-size: 12px;
        text-decoration: none;
        text-overflow: ellipsis;
        white-space: nowrap;

        &:hover {
            color: var(--color-text);
        }
    }

    &__actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px;
    }

    &__copy {
        display: flex;
        overflow: hidden;
        border: 1px solid var(--color-border);
        border-radius: var(--radius-sm);
        background: var(--color-surface);
    }

    &__copy-button {
        height: 26px;
        padding: 0 9px;
        border: none;
        background: transparent;
        color: var(--color-text-control);
        font-size: 12.5px;
        white-space: nowrap;
        cursor: pointer;

        & + & {
            border-left: 1px solid var(--color-border);
        }

        &:hover {
            background: var(--color-hover-subtle);
        }
    }

    &__actions &__revoke {
        margin-left: auto;
        color: var(--color-danger);

        &:hover {
            background: var(--color-danger-bg);
            color: var(--color-danger);
        }
    }
}
</style>
