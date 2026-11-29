import { reactive } from 'vue';

let nextId = 0;
const timers = new Map();
export const notifications = reactive([]);

export function showNotification(type, message) {
    const text = typeof message === 'string' ? message.trim() : '';
    if (!text) return;

    const id = ++nextId;
    notifications.push({ id, type, message: text });
    if (notifications.length > 4) dismissNotification(notifications[0].id);
    timers.set(id, window.setTimeout(() => dismissNotification(id), type === 'error' ? 7000 : 4500));
}

export function dismissNotification(id) {
    const index = notifications.findIndex((notification) => notification.id === id);
    if (index !== -1) notifications.splice(index, 1);

    window.clearTimeout(timers.get(id));
    timers.delete(id);
}