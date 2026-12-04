import { ref } from 'vue';
import { defineStore } from 'pinia';
import api from '@/api/client';

export const useUserStore = defineStore('user', () => {
    const user = ref({
        id: null,
        name: '',
        login: '',
        isAdmin: false,
    });

    async function load() {
        const { data } = await api.get('/me');

        if (typeof data?.name !== 'string' || typeof data.login !== 'string') {
            throw new Error('Unexpected user response');
        }

        user.value = {
            id: data.id,
            name: data.name,
            login: data.login,
            isAdmin: data.isAdmin === true,
        };
    }

    async function changePassword(currentPassword, newPassword) {
        await api.put('/me/password', { currentPassword, newPassword });
    }

    return { user, load, changePassword };
});
