import { createRouter, createWebHistory } from 'vue-router';
import NotesLayout from '@/layouts/NotesLayout.vue';
import HomeView from '@/views/HomeView.vue';
import { useNotesStore } from '@/stores/notes';
import { useUserStore } from '@/stores/user';
import { noteRoute, parseNoteKey } from '@/utils/noteKey';

const router = createRouter({
    history: createWebHistory('/app/'),
    routes: [
        {
            path: '/',
            component: NotesLayout,
            children: [
                {
                    path: '',
                    name: 'home',
                    component: HomeView,
                },
                {
                    path: 'notes/:key(N-\\d+)',
                    name: 'note',
                    component: () => import('@/views/NoteView.vue'),
                    props: (route) => ({
                        id: useNotesStore().findByNumber(parseNoteKey(route.params.key))?.id ?? '',
                    }),
                },
                {
                    path: 'notes/:id(\\d+)',
                    redirect: (to) => {
                        const note = useNotesStore().find(to.params.id);

                        return note ? noteRoute(note) : { name: 'home' };
                    },
                },
            ],
        },
        {
            path: '/settings',
            component: () => import('@/layouts/SettingsLayout.vue'),
            children: [
                {
                    path: '',
                    name: 'settings',
                    redirect: { name: 'settings-password' },
                },
                {
                    path: 'password',
                    name: 'settings-password',
                    component: () => import('@/views/settings/SettingsPasswordView.vue'),
                },
                {
                    path: 'appearance',
                    name: 'settings-appearance',
                    component: () => import('@/views/settings/SettingsAppearanceView.vue'),
                },
                {
                    path: 'services',
                    name: 'settings-services',
                    component: () => import('@/views/settings/SettingsServicesView.vue'),
                },
                {
                    path: 'ai',
                    name: 'settings-ai',
                    component: () => import('@/views/settings/SettingsAiView.vue'),
                },
                {
                    path: 'users',
                    name: 'settings-users',
                    component: () => import('@/views/settings/SettingsUsersView.vue'),
                    meta: { requiresAdmin: true },
                },
                {
                    path: 'css',
                    name: 'settings-css',
                    component: () => import('@/views/settings/SettingsCssView.vue'),
                    meta: { requiresAdmin: true },
                },
            ],
        },
        {
            path: '/:pathMatch(.*)*',
            name: 'not-found',
            component: () => import('@/views/NotFoundView.vue'),
        },
    ],
});

router.beforeEach((to) => {
    if (to.matched.some((route) => route.meta.requiresAdmin) && !useUserStore().user.isAdmin) {
        return { name: 'home' };
    }
});

export default router;
