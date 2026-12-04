import { ref } from 'vue';
import { defineStore } from 'pinia';
import api from '@/api/client';
import { useUserStore } from '@/stores/user';

export const useUsersStore = defineStore('users', () => {
    const userStore = useUserStore();

    const users = ref([]);

    async function load() {
        const { data } = await api.get('/user');

        users.value = data;
    }

    async function create({ name, login, role, password }) {
        const { data } = await api.post('/user/create', { name, login, role, password });

        users.value.push(data);
    }

    async function update(id, { name, login, role, password }) {
        const { data } = await api.put(`/user/${id}/edit`, { name, login, role, password });

        Object.assign(
            users.value.find((user) => user.id === id),
            data,
        );

        if (id === userStore.user.id) {
            Object.assign(userStore.user, { name: data.name, login: data.login, isAdmin: data.role === 'admin' });
        }
    }

    async function remove(id) {
        await api.delete(`/user/${id}`);

        users.value = users.value.filter((user) => user.id !== id);
    }

    return { users, load, create, update, remove };
});
