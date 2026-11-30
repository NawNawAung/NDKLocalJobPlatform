import axios from 'axios';
import { apiErrorMessage } from './formErrors.js';
import { requestAuthentication } from './authPrompt.js';
import { showNotification } from './notifications.js';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
window.axios.interceptors.response.use(
    response => {
        const method = response.config?.method?.toLowerCase();
        if (!response.config?.suppressSuccessNotification && ['post', 'put', 'patch', 'delete'].includes(method)) {
            showNotification('success', response.data?.message ?? 'Action completed successfully.');
        }
        return response;
    },
    error => {
        if (error.response?.status === 401) {
            const requestPath = new URL(error.config?.url ?? '/', window.location.origin).pathname;
            requestAuthentication(requestPath.startsWith('/api/admin/') ? 'admin' : error.config?.authPromptContext ?? 'account');
        } else if (!axios.isCancel(error)) {
            const validationErrors = Object.values(error.response?.data?.errors ?? {}).flat();
            const message = validationErrors.length
                ? validationErrors.join(' ')
                : apiErrorMessage(error);
            showNotification('error', message);
        }
        return Promise.reject(error);
    },
);
