<script setup>
import { computed, onMounted } from 'vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import { useTheme } from '@/composables/useTheme';
import { formatDateTime, t } from '@/i18n';
import { useAssistantStore } from '@/stores/assistant';
import { useServicesStore } from '@/stores/services';
import { useStylesStore } from '@/stores/styles';
import { useUserStore } from '@/stores/user';
import { useUsersStore } from '@/stores/users';
import { appVersion } from '@/utils/appVersion';
import { countCssRules } from '@/utils/scopeCss';

const assistant = useAssistantStore();
const servicesStore = useServicesStore();
const stylesStore = useStylesStore();
const userStore = useUserStore();
const usersStore = useUsersStore();
const { theme } = useTheme();

onMounted(() => {
    servicesStore.load();
    assistant.loadKeys();

    if (userStore.user.isAdmin) {
        usersStore.load();
    }
});

const buildDate = appVersion.buildDate ? formatDateTime(appVersion.buildDate) : null;

const aiDescription = computed(() => {
    const key = assistant.activeKey;

    return key
        ? t(`settings.ai.nav.${key.source}`, { provider: assistant.providerLabel(key.provider) })
        : t('settings.ai.nav.none');
});

const sections = computed(() => [
    {
        title: t('settings.sections.account'),
        items: [
            {
                to: { name: 'settings-password' },
                label: t('settings.password.title'),
                description: t('settings.password.nav_description'),
            },
            {
                to: { name: 'settings-appearance' },
                label: t('settings.appearance.title'),
                description: t(`settings.appearance.themes.${theme.value}`),
            },
            {
                to: { name: 'settings-services' },
                label: t('settings.services.title'),
                description: t('settings.services.nav_description', { count: servicesStore.services.length }),
            },
            {
                to: { name: 'settings-ai' },
                label: t('settings.ai.title'),
                description: aiDescription.value,
            },
        ],
    },
    ...(userStore.user.isAdmin
        ? [
              {
                  title: t('settings.sections.admin'),
                  items: [
                      {
                          to: { name: 'settings-users' },
                          label: t('settings.users.title'),
                          description: t('settings.users.nav_description', { count: usersStore.users.length }),
                      },
                      {
                          to: { name: 'settings-css' },
                          label: t('settings.css.title'),
                          description: t('note_css.rules', { count: countCssRules(stylesStore.appCss) }),
                      },
                  ],
              },
          ]
        : []),
]);
</script>

<template>
    <div class="settings-layout">
        <aside class="settings-layout__nav">
            <BaseButton variant="ghost" :to="{ name: 'home' }" class="settings-layout__back">{{
                $t('settings.back')
            }}</BaseButton>
            <h1 class="settings-layout__title">{{ $t('settings.title') }}</h1>

            <nav class="settings-layout__sections" :aria-label="$t('settings.title')">
                <section v-for="section in sections" :key="section.title" class="settings-layout__section">
                    <h2 class="settings-layout__section-title">{{ section.title }}</h2>
                    <RouterLink
                        v-for="item in section.items"
                        :key="item.label"
                        :to="item.to"
                        class="settings-layout__item"
                        active-class="settings-layout__item--active"
                    >
                        <span class="settings-layout__item-label">{{ item.label }}</span>
                        <span class="settings-layout__item-description">{{ item.description }}</span>
                    </RouterLink>
                </section>
            </nav>

            <a href="/logout" class="settings-layout__logout">{{ $t('settings.logout') }}</a>

            <footer class="settings-layout__version">
                <span>{{ $t('settings.version.label', { version: appVersion.version }) }}</span>
                <code v-if="appVersion.commit" class="settings-layout__commit">{{ appVersion.commit }}</code>
                <span v-if="buildDate">{{ $t('settings.version.built', { date: buildDate }) }}</span>
            </footer>
        </aside>

        <main class="settings-layout__main">
            <RouterView />
        </main>
    </div>
</template>

<style lang="scss" scoped>
.settings-layout {
    display: flex;
    height: 100vh;
    overflow: hidden;

    &__nav {
        display: flex;
        flex: none;
        flex-direction: column;
        gap: 4px;
        width: var(--settings-nav-width);
        padding: 16px 10px;
        border-right: 1px solid var(--color-border-subtle);
        background: var(--color-bg-sunken);
    }

    &__back {
        align-self: flex-start;
        font-size: 13px;
    }

    &__title {
        margin: 0;
        padding: 10px 10px 12px;
        font-size: 18px;
        font-weight: 600;
    }

    &__sections {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    &__section {
        display: flex;
        flex-direction: column;
    }

    &__section-title {
        margin: 0;
        padding: 0 10px 6px;
        color: var(--color-text-muted);
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }

    &__item {
        display: flex;
        flex-direction: column;
        gap: 1px;
        padding: 8px 10px;
        border-radius: 7px;
        color: var(--color-text);
        text-decoration: none;

        &:hover {
            background: var(--color-hover);
            color: var(--color-text);
        }

        &--active,
        &--active:hover {
            background: var(--color-selected);
        }
    }

    &__item-label {
        font-size: 13.5px;
        font-weight: 500;
    }

    &__item-description {
        color: var(--color-text-muted);
        font-size: 11.5px;
    }

    &__logout {
        margin-top: auto;
        padding: 8px 10px;
        border-radius: 7px;
        color: var(--color-danger);
        font-size: 13px;
        text-decoration: none;

        &:hover {
            background: var(--color-danger-bg);
            color: var(--color-danger);
        }
    }

    &__version {
        display: flex;
        flex-wrap: wrap;
        gap: 2px 8px;
        padding: 8px 10px 0;
        color: var(--color-text-faint);
        font-size: 11px;
    }

    &__commit {
        font-family: var(--font-mono);
    }

    &__main {
        flex: 1;
        min-width: 0;
        overflow: auto;
        background: var(--color-surface);
    }
}
</style>
