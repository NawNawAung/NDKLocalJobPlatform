export function apiFieldErrors(exception) {
    const errors = exception?.response?.data?.errors;
    if (!errors || typeof errors !== 'object') return {};
    return Object.fromEntries(
        Object.entries(errors).map(([field, messages]) => [
            field,
            Array.isArray(messages) ? messages : [String(messages)],
        ]),
    );
}

export function apiErrorMessage(exception, fallback = 'Unable to save changes right now. Please check your connection and try again.') {
    if (!exception?.response) {
        return 'Unable to connect right now. Please check your connection and try again.';
    }
    const status = exception.response.status;
    if (status === 401) return 'Your session has expired. Please sign in again.';
    if (status === 403) return 'You do not have permission to complete this action.';
    if (status === 404) return 'The requested information could not be found.';
    if (status === 409) return 'This information conflicts with an existing record.';
    if (status === 422) {
        const fields = apiFieldErrors(exception);
        const messages = Object.values(fields).flat();
        return messages[0] || 'Please review the highlighted fields and try again.';
    }
    if (status === 429) return 'Too many attempts. Please wait a moment and try again.';
    if (status >= 500) return 'The server is temporarily unavailable. Please try again shortly.';
    return exception.response.data?.message || fallback;
}

export function requiredError(label) {
    return `Please enter ${label}.`;
}

export function isValidEmail(value) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value ?? '').trim());
}

export function isValidUrl(value) {
    if (!String(value ?? '').trim()) return true;
    try {
        const url = new URL(value);
        return ['http:', 'https:'].includes(url.protocol);
    } catch {
        return false;
    }
}

export function validatePasswordConfirmation(password, confirmation) {
    if (!confirmation) return 'Please confirm your password.';
    if (password !== confirmation) return 'Passwords do not match.';
    return '';
}
