<script setup>
import { dismissNotification, notifications } from '../notifications.js';
</script>

<template>
    <div class="pointer-events-none fixed inset-x-4 top-4 z-[120] flex flex-col items-end gap-3 sm:left-auto sm:right-6 sm:w-[min(26rem,calc(100vw-3rem))]" aria-live="polite">
        <TransitionGroup name="toast" tag="div" class="flex w-full flex-col gap-3">
            <section v-for="notification in notifications" :key="notification.id" class="pointer-events-auto flex w-full items-start gap-3 rounded-xl border bg-white p-4 shadow-lg" :class="notification.type === 'error' ? 'border-red-200' : 'border-emerald-200'" :role="notification.type === 'error' ? 'alert' : 'status'">
                <i :class="notification.type === 'error' ? 'ti ti-alert-circle text-red-700' : 'ti ti-circle-check text-emerald-700'" class="mt-0.5 shrink-0 text-xl" aria-hidden="true" />
                <p class="min-w-0 flex-1 text-sm leading-5" :class="notification.type === 'error' ? 'text-red-900' : 'text-emerald-900'">{{ $t(notification.message) }}</p>
                <button type="button" class="shrink-0 rounded p-1 text-slate-500 hover:bg-slate-100 hover:text-slate-900" aria-label="Dismiss notification" @click="dismissNotification(notification.id)"><i class="ti ti-x" aria-hidden="true" /></button>
            </section>
        </TransitionGroup>
    </div>
</template>

<style scoped>
.toast-enter-active,
.toast-leave-active,
.toast-move {
    transition: opacity 180ms ease, transform 180ms ease;
}

.toast-enter-from,
.toast-leave-to {
    opacity: 0;
    transform: translateY(-0.5rem);
}

.toast-leave-active {
    position: absolute;
}
</style>