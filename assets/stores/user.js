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

        if (typeof data?.fullname !== 'string' || typeof data.username !== 'string') {
            throw new Error('Unexpected user response');
        }

        user.value = {
            id: data.id,
            name: data.fullname,
            login: data.username,
            isAdmin: data.isAdmin === true,
        };
    }

    return { user, load };
});
