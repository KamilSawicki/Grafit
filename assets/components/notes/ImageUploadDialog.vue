<script setup>
import { computed, onUnmounted, ref } from 'vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDialog from '@/components/ui/BaseDialog.vue';
import { IMAGE_TYPES, imageError } from '@/editor/images';

const emit = defineEmits(['insert', 'close']);

const items = ref([]);
const isDragging = ref(false);
const validFiles = computed(() => items.value.filter((item) => !item.error).map((item) => item.file));

function add(files) {
    items.value = [
        ...items.value,
        ...[...files].map((file) => ({
            id: crypto.randomUUID(),
            file,
            error: imageError(file),
            preview: IMAGE_TYPES.includes(file.type) ? URL.createObjectURL(file) : null,
        })),
    ];
}

function remove(item) {
    if (item.preview) {
        URL.revokeObjectURL(item.preview);
    }

    items.value = items.value.filter((candidate) => candidate !== item);
}

function onChange(event) {
    add(event.target.files);
    event.target.value = '';
}

function onDrop(event) {
    isDragging.value = false;
    add(event.dataTransfer.files);
}

function formatSize(bytes) {
    return `${(bytes / 1_000_000).toLocaleString(document.documentElement.lang, { maximumFractionDigits: 1 })} MB`;
}

function insert() {
    emit('insert', validFiles.value);
}

onUnmounted(() => items.value.forEach((item) => item.preview && URL.revokeObjectURL(item.preview)));
</script>

<template>
    <BaseDialog :title="$t('editor.image.dialog.title')" :width="480" @close="emit('close')">
        <label
            class="upload__zone"
            :class="{ 'upload__zone--dragging': isDragging }"
            @dragover.prevent="isDragging = true"
            @dragleave="isDragging = false"
            @drop.prevent="onDrop"
        >
            <input type="file" class="upload__input" :accept="IMAGE_TYPES.join(',')" multiple @change="onChange" />
            <span class="upload__prompt">{{ $t('editor.image.dialog.drop') }}</span>
            <span class="upload__hint">{{ $t('editor.image.dialog.hint') }}</span>
        </label>

        <ul v-if="items.length" class="upload__list">
            <li v-for="item in items" :key="item.id" class="upload__item">
                <img v-if="item.preview" :src="item.preview" alt="" class="upload__thumb" />
                <span v-else class="upload__thumb" />
                <span class="upload__text">
                    <span class="upload__name">{{ item.file.name }}</span>
                    <span v-if="item.error" class="upload__error">{{ item.error }}</span>
                    <span v-else class="upload__size">{{ formatSize(item.file.size) }}</span>
                </span>
                <BaseButton
                    variant="ghost"
                    square
                    :title="$t('editor.image.dialog.remove')"
                    :aria-label="$t('editor.image.dialog.remove')"
                    @click="remove(item)"
                >
                    ×
                </BaseButton>
            </li>
        </ul>

        <template #footer>
            <BaseButton size="md" @click="emit('close')">{{ $t('editor.image.dialog.cancel') }}</BaseButton>
            <BaseButton variant="primary" size="md" :disabled="validFiles.length === 0" @click="insert">
                {{ $t('editor.image.dialog.insert', { count: validFiles.length }) }}
            </BaseButton>
        </template>
    </BaseDialog>
</template>

<style lang="scss" scoped>
.upload {
    &__zone {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 4px;
        padding: 28px 16px;
        border: 1.5px dashed var(--color-border-hover);
        border-radius: var(--radius-md);
        background: var(--color-bg-sunken);
        text-align: center;
        cursor: pointer;

        &:hover,
        &:focus-within,
        &--dragging {
            border-color: var(--color-accent);
            background: var(--color-accent-drop);
        }
    }

    &__input {
        position: absolute;
        width: 1px;
        height: 1px;
        opacity: 0;
    }

    &__prompt {
        color: var(--color-text);
        font-size: 13.5px;
        font-weight: 500;
    }

    &__hint {
        color: var(--color-text-muted);
        font-size: 12px;
    }

    &__list {
        display: flex;
        flex-direction: column;
        gap: 6px;
        max-height: 240px;
        margin: 0;
        padding: 0;
        overflow: auto;
        list-style: none;
    }

    &__item {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    &__thumb {
        flex: none;
        width: 40px;
        height: 40px;
        border-radius: var(--radius-sm);
        background: var(--color-hover);
        object-fit: cover;
    }

    &__text {
        display: flex;
        flex: 1;
        flex-direction: column;
        min-width: 0;
    }

    &__name {
        overflow: hidden;
        font-size: 13px;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    &__size {
        color: var(--color-text-muted);
        font-size: 12px;
    }

    &__error {
        color: var(--color-danger);
        font-size: 12px;
    }
}
</style>
