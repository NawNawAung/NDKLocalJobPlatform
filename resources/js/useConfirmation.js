import { ref } from 'vue';

export function useConfirmation() {
    const confirmation = ref(null);
    let settle;

    function askConfirmation(options) {
        return new Promise((resolve) => {
            settle = resolve;
            confirmation.value = options;
        });
    }

    function resolveConfirmation(confirmed) {
        const resolve = settle;
        settle = null;
        confirmation.value = null;
        resolve?.(confirmed);
    }

    return { confirmation, askConfirmation, resolveConfirmation };
}
