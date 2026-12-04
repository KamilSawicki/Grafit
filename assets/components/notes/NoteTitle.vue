<script setup>
defineProps({
    title: {
        type: String,
        required: true,
    },
});
</script>

<template>
    <span v-if="title.trim()">{{ title }}</span>
    <span v-else class="note-title--untitled">{{ $t('note.untitled') }}</span>
</template>

<style lang="scss" scoped>
.note-title--untitled {
    color: var(--color-text-faint);
    font-style: italic;
}
</style>
