import axios from 'axios';

const client = axios.create({
    baseURL: '/api',
    headers: {
        Accept: 'application/json',
    },
});

const unauthorizedListeners = new Set();

client.interceptors.response.use(undefined, (error) => {
    if (error.response?.status === 401) {
        unauthorizedListeners.forEach((listener) => listener());
    }

    return Promise.reject(error);
});

export function onUnauthorized(listener) {
    unauthorizedListeners.add(listener);
}

export default client;
