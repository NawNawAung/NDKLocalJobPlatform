<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    confirmation: { type: Object, default: null },
    busy: { type: Boolean, default: false },
});
const emit = defineEmits(['confirm', 'cancel']);
const confirmButton = ref(null);
const cancelButton = ref(null);
let previousFocus = null;

function onKeydown(event) {
    if (event.key === 'Escape' && !props.busy) {
        event.preventDefault();
        emit('cancel');
    }
}

function trapFocus(event) {
    if (event.key !== 'Tab') return;
    const buttons = event.currentTarget.querySelectorAll('button:not(:disabled)');
    const first = buttons[0];
    const last = buttons[buttons.length - 1];
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last?.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first?.focus();
    }
}

watch(() => props.confirmation, async (confirmation) => {
    if (confirmation) {
        previousFocus = document.activeElement;
        window.addEventListener('keydown', onKeydown);
        await nextTick();
        (confirmation.danger ? cancelButton.value : confirmButton.value)?.focus();
    } else {
        window.removeEventListener('keydown', onKeydown);
        previousFocus?.focus?.();
        previousFocus = null;
    }
});

onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Teleport to="body">
        <div v-if="confirmation" class="fixed inset-0 z-[130] flex items-end justify-center bg-slate-950/55 p-0 backdrop-blur-[2px] sm:items-center sm:p-5" @click.self="!busy && $emit('cancel')">
            <section class="w-full max-w-md rounded-t-2xl bg-white p-6 shadow-2xl sm:rounded-2xl sm:p-7" role="alertdialog" aria-modal="true" aria-labelledby="confirmation-title" aria-describedby="confirmation-description" @keydown="trapFocus">
                <div class="grid h-11 w-11 place-items-center rounded-xl" :class="confirmation.danger ? 'bg-red-50 text-red-700' : 'bg-blue-50 text-blue-800'"><i :class="`ti ${confirmation.icon || (confirmation.danger ? 'ti-alert-triangle' : 'ti-info-circle')} text-xl`" aria-hidden="true" /></div>
                <h2 id="confirmation-title" class="mt-4 text-lg font-bold text-slate-950">{{ confirmation.title }}</h2>
                <p id="confirmation-description" class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-600">{{ confirmation.message }}</p>
                <div v-if="confirmation.details?.length" class="mt-4 rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <ul class="space-y-2 text-sm text-slate-700">
                        <li v-for="detail in confirmation.details" :key="detail" class="flex items-start gap-2"><i class="ti ti-point-filled mt-0.5 text-blue-700" aria-hidden="true" /><span>{{ detail }}</span></li>
                    </ul>
                </div>
                <footer class="mt-6 flex flex-col-reverse gap-2 border-t border-slate-100 pt-4 sm:flex-row sm:justify-end">
                    <button ref="cancelButton" type="button" :disabled="busy" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50" @click="$emit('cancel')">{{ confirmation.cancelLabel || 'Go back' }}</button>
                    <button ref="confirmButton" type="button" :disabled="busy" class="inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition disabled:cursor-wait disabled:opacity-60" :class="confirmation.danger ? 'bg-red-700 hover:bg-red-800' : 'bg-[var(--brand-primary)] hover:bg-[var(--brand-primary-hover)]'" @click="$emit('confirm')"><i v-if="busy" class="ti ti-loader-2 animate-spin" aria-hidden="true" />{{ busy ? 'Please wait…' : confirmation.confirmLabel || 'Confirm' }}</button>
                </footer>
            </section>
        </div>
    </Teleport>
</template>
