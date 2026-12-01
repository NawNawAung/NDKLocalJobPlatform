<script setup>
const bootstrap = window.__AUTH_BOOTSTRAP__ ?? {};

function errorFor(field) {
    return bootstrap.errors?.[field]?.[0] ?? '';
}

const resetError = errorFor('token');
</script>

<template>
    <section class="px-5 py-12 sm:px-8 sm:py-16">
        <div class="mx-auto max-w-xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-10">
            <a href="/" class="flex justify-center" aria-label="NDK Job Platform home">
                <img :src="'/images/brand/NDKJobPlatformLogo-auth.jpeg'" alt="NDK Job Platform logo" class="h-20 w-20 object-contain sm:h-24 sm:w-24">
            </a>
            <h1 class="mt-6 text-2xl font-bold tracking-tight text-[var(--brand-ink)]">{{ $t('Reset your password') }}</h1>
            <p class="mt-2 text-sm leading-6 text-slate-600">{{ $t('Choose a new password for your account.') }}</p>
            <p v-if="resetError" class="mt-5 rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-800" role="alert">{{ $t(resetError) }}</p>

            <form action="/reset-password" method="post" class="mt-6 space-y-5">
                <input type="hidden" name="_token" :value="bootstrap.csrfToken">
                <input type="hidden" name="token" :value="bootstrap.resetToken">
                <div>
                    <label for="reset-email" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ $t('Email address') }}</label>
                    <input id="reset-email" name="email" type="email" autocomplete="email" required maxlength="255" :value="bootstrap.old?.email ?? bootstrap.resetEmail ?? ''" :aria-invalid="Boolean(errorFor('email'))" class="w-full rounded-lg border border-slate-300 px-3.5 py-3 text-sm text-slate-900 outline-none transition focus:border-[var(--brand-primary)] focus:ring-4 focus:ring-blue-100">
                    <p v-if="errorFor('email')" class="mt-1.5 text-sm text-red-700" role="alert">{{ $t(errorFor('email')) }}</p>
                </div>
                <div>
                    <label for="new-password" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ $t('New password') }}</label>
                    <input id="new-password" name="password" type="password" autocomplete="new-password" required minlength="8" :aria-invalid="Boolean(errorFor('password'))" class="w-full rounded-lg border border-slate-300 px-3.5 py-3 text-sm text-slate-900 outline-none transition focus:border-[var(--brand-primary)] focus:ring-4 focus:ring-blue-100">
                    <p v-if="errorFor('password')" class="mt-1.5 text-sm text-red-700" role="alert">{{ $t(errorFor('password')) }}</p>
                </div>
                <div>
                    <label for="new-password-confirmation" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ $t('Confirm new password') }}</label>
                    <input id="new-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="8" class="w-full rounded-lg border border-slate-300 px-3.5 py-3 text-sm text-slate-900 outline-none transition focus:border-[var(--brand-primary)] focus:ring-4 focus:ring-blue-100">
                </div>
                <button type="submit" class="w-full rounded-lg bg-[var(--brand-primary)] px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-[var(--brand-primary-hover)] focus:outline-none focus:ring-4 focus:ring-blue-200">{{ $t('Reset password') }}</button>
            </form>
        </div>
    </section>
</template>
