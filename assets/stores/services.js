import { ref } from 'vue';
import { defineStore } from 'pinia';
import api from '@/api/client';

export const useServicesStore = defineStore('services', () => {
    const services = ref([]);

    async function load() {
        const { data } = await api.get('/oauth-client');

        services.value = data;
    }

    async function create({ name, redirectUris }) {
        const { data } = await api.post('/oauth-client/create', { name, redirectUris });

        services.value.push(data.client);

        return data;
    }

    async function update(id, { name, redirectUris }) {
        const { data } = await api.put(`/oauth-client/${id}/edit`, { name, redirectUris });

        Object.assign(
            services.value.find((service) => service.id === id),
            data,
        );
    }

    async function revoke(id) {
        await api.post(`/oauth-client/${id}/revoke`);
    }

    async function remove(id) {
        await api.delete(`/oauth-client/${id}`);

        services.value = services.value.filter((service) => service.id !== id);
    }

    return { services, load, create, update, revoke, remove };
});
