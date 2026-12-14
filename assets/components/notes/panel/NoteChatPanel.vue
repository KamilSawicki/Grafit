<script setup>
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { useRouter } from 'vue-router';
import BaseButton from '@/components/ui/BaseButton.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import { renderMarkdown } from '@/markdown';
import { useAssistantStore } from '@/stores/assistant';
import { useNoteStore } from '@/stores/note';
import { useNotesStore } from '@/stores/notes';
import { noteRoute } from '@/utils/noteKey';

const router = useRouter();
const assistant = useAssistantStore();
const noteStore = useNoteStore();
const notesStore = useNotesStore();

const draft = ref('');
const isClearing = ref(false);
const list = useTemplateRef('list');
const input = useTemplateRef('input');

const noteId = computed(() => noteStore.note.id);
const conversation = computed(() => assistant.conversation(noteId.value));

watch(
    noteId,
    (id) => {
        draft.value = '';
        assistant.load(id);
    },
    { immediate: true },
);

watch(
    () => [conversation.value.messages.length, conversation.value.pending],
    async () => {
        await nextTick();
        list.value?.scrollTo({ top: list.value.scrollHeight });
    },
    { immediate: true },
);

function noteLink(number) {
    const note = notesStore.findByNumber(number);

    return note ? router.resolve(noteRoute(note)).href : null;
}

function openNoteLink(event) {
    const link = event.target.closest('a[data-note-key]');

    if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
        return;
    }

    event.preventDefault();
    router.push({ name: 'note', params: { key: link.dataset.noteKey } });
}

async function send() {
    const message = draft.value.trim();

    if (!message || conversation.value.pending) {
        return;
    }

    draft.value = '';

    if (!(await assistant.ask(noteId.value, message)) && !draft.value) {
        draft.value = message;
    }

    await nextTick();
    input.value?.focus();
}

function onKeydown(event) {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        send();
    }
}

async function clear() {
    isClearing.value = false;
    await assistant.clear(noteId.value);
}
</script>

<template>
    <div class="chat">
        <div class="chat__bar">
            <span
                v-if="assistant.activeKey"
                class="chat__key"
                :title="assistant.providerLabel(assistant.activeKey.provider)"
            >
                {{ $t(`chat.key.${assistant.activeKey.source}`, { model: assistant.activeKey.model }) }}
            </span>
            <RouterLink class="chat__settings" :to="{ name: 'settings-ai' }">{{ $t('chat.settings') }}</RouterLink>
        </div>

        <ol ref="list" class="chat__messages" aria-live="polite" @click="openNoteLink">
            <li v-if="conversation.loaded && !conversation.messages.length && !conversation.error" class="chat__empty">
                {{ $t('chat.empty') }}
            </li>
            <li
                v-for="message in conversation.messages"
                :key="message.id"
                class="chat__message"
                :class="`chat__message--${message.role}`"
            >
                <span class="chat__author">
                    {{ message.role === 'user' ? $t('chat.you') : $t('chat.assistant') }}
                </span>
                <p v-if="message.role === 'user'" class="chat__text">{{ message.content }}</p>
                <!-- eslint-disable-next-line vue/no-v-html -- markdown-it escapes HTML in the content (html: false). -->
                <div v-else class="chat__text chat__markdown" v-html="renderMarkdown(message.content, { noteLink })" />
            </li>
            <li v-if="conversation.pending" class="chat__message chat__message--assistant chat__message--pending">
                <span class="chat__author">{{ $t('chat.assistant') }}</span>
                <p class="chat__text">{{ $t('chat.thinking') }}</p>
            </li>
        </ol>

        <p v-if="conversation.error" class="chat__error" role="alert">
            {{ $t(`chat.errors.${conversation.error}`) }}
        </p>

        <form class="chat__form" @submit.prevent="send">
            <textarea
                ref="input"
                v-model="draft"
                class="chat__input"
                rows="3"
                :aria-label="$t('chat.input.label')"
                :placeholder="$t('chat.input.placeholder')"
                @keydown="onKeydown"
            />
            <div class="chat__actions">
                <BaseButton
                    v-if="conversation.messages.length"
                    variant="ghost"
                    :disabled="conversation.pending"
                    @click="isClearing = true"
                >
                    {{ $t('chat.clear') }}
                </BaseButton>
                <BaseButton variant="primary" size="md" type="submit" :disabled="!draft.trim() || conversation.pending">
                    {{ $t('chat.send') }}
                </BaseButton>
            </div>
        </form>

        <ConfirmDialog
            v-if="isClearing"
            :title="$t('chat.clear_confirm.title')"
            :message="$t('chat.clear_confirm.message')"
            :confirm-label="$t('chat.clear_confirm.confirm')"
            :cancel-label="$t('chat.clear_confirm.cancel')"
            @confirm="clear"
            @cancel="isClearing = false"
        />
    </div>
</template>

<style lang="scss" scoped>
.chat {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 10px;
    min-height: 0;

    &__bar {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 12px;
    }

    &__key {
        flex: 1;
        min-width: 0;
        overflow: hidden;
        color: var(--color-text-muted);
        font-family: var(--font-mono);
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    &__settings {
        color: var(--color-text-muted);
        white-space: nowrap;

        &:hover {
            color: var(--color-text);
        }
    }

    &__messages {
        display: flex;
        flex: 1;
        flex-direction: column;
        gap: 12px;
        min-height: 120px;
        margin: 0;
        padding: 0 8px 0 0;
        overflow: auto;
        list-style: none;
    }

    &__empty {
        margin: auto 0;
        color: var(--color-text-muted);
        font-size: 13.5px;
        line-height: 1.7;
        text-align: center;
    }

    &__message {
        display: flex;
        flex-direction: column;
        gap: 4px;
        max-width: 92%;

        &--user {
            align-self: flex-end;
            align-items: flex-end;
        }

        &--pending .chat__text {
            color: var(--color-text-muted);
            font-style: italic;
        }
    }

    &__author {
        color: var(--color-text-muted);
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }

    &__text {
        margin: 0;
        padding: 8px 11px;
        border-radius: var(--radius-md);
        background: var(--color-surface);
        border: 1px solid var(--color-border-subtle);
        color: var(--color-text);
        font-size: 13.5px;
        line-height: 1.7;
        overflow-wrap: anywhere;
        white-space: pre-wrap;
    }

    &__message--user &__text {
        border-color: transparent;
        background: var(--color-accent-drop);
    }

    &__markdown {
        white-space: normal;

        :deep(> :first-child) {
            margin-top: 0;
        }

        :deep(> :last-child) {
            margin-bottom: 0;
        }

        :deep(p),
        :deep(ul),
        :deep(ol),
        :deep(pre),
        :deep(blockquote),
        :deep(table) {
            margin: 0 0 8px;
        }

        :deep(h1),
        :deep(h2),
        :deep(h3),
        :deep(h4) {
            margin: 10px 0 6px;
            font-size: 1.05em;
        }

        :deep(ul),
        :deep(ol) {
            padding-left: 20px;
        }

        :deep(code) {
            font-family: var(--font-mono);
            font-size: 0.92em;
        }

        :deep(pre) {
            overflow: auto;
            padding: 8px;
            border-radius: var(--radius-sm);
            background: var(--color-bg-sunken);
        }

        :deep(table) {
            border-collapse: collapse;
        }

        :deep(th),
        :deep(td) {
            padding: 2px 6px;
            border: 1px solid var(--color-border-subtle);
        }
    }

    &__error {
        margin: 0;
        color: var(--color-danger);
        font-size: 12.5px;
    }

    &__form {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    &__input {
        box-sizing: border-box;
        width: 100%;
        padding: 8px 10px;
        border: 1px solid var(--color-border);
        border-radius: var(--radius-sm);
        background: var(--color-surface);
        color: var(--color-text);
        font: inherit;
        font-size: 13.5px;
        line-height: 1.7;
        resize: vertical;

        &:focus {
            border-color: var(--color-accent);
            outline: none;
        }
    }

    &__actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
    }
}
</style>
