<script setup>
import SessionExpiredDialog from '@/components/layout/SessionExpiredDialog.vue';
import { useSessionMonitor } from '@/composables/useSessionMonitor';
import { useSessionStore } from '@/stores/session';

const session = useSessionStore();

useSessionMonitor();
</script>

<template>
    <RouterView />
    <SessionExpiredDialog v-if="session.isExpired" />
</template>
