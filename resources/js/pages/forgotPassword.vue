<script setup>
const bootstrap = window.__AUTH_BOOTSTRAP__ ?? {};

function errorFor(field) {
    return bootstrap.errors?.[field]?.[0] ?? '';
}
</script>

<template>
    <section class="px-5 py-12 sm:px-8 sm:py-16">
        <div class="mx-auto max-w-xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-10">
            <a href="/" class="flex justify-center" aria-label="NDK Job Platform home">
                <img :src="'/images/brand/NDKJobPlatformLogo-auth.jpeg'" alt="NDK Job Platform logo" class="h-20 w-20 object-contain sm:h-24 sm:w-24">
            </a>
            <h1 class="mt-6 text-2xl font-bold tracking-tight text-[var(--brand-ink)]">{{ $t('Forgot password?') }}</h1>
            <p class="mt-2 text-sm leading-6 text-slate-600">{{ $t('Enter the email address associated with your account and we will send a reset link if it exists.') }}</p>
            <p v-if="bootstrap.status" class="mt-5 rounded-lg bg-emerald-50 px-3 py-2.5 text-sm text-emerald-800" role="status">{{ $t(bootstrap.status) }}</p>

            <form action="/forgot-password" method="post" class="mt-6 space-y-5">
                <input type="hidden" name="_token" :value="bootstrap.csrfToken">
                <div>
                    <label for="reset-email" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ $t('Email address') }}</label>
                    <input id="reset-email" name="email" type="email" autocomplete="email" required maxlength="255" :value="bootstrap.old?.email ?? ''" :aria-invalid="Boolean(errorFor('email'))" class="w-full rounded-lg border border-slate-300 px-3.5 py-3 text-sm text-slate-900 outline-none transition focus:border-[var(--brand-primary)] focus:ring-4 focus:ring-blue-100">
                    <p v-if="errorFor('email')" class="mt-1.5 text-sm text-red-700" role="alert">{{ $t(errorFor('email')) }}</p>
                </div>
                <button type="submit" class="w-full rounded-lg bg-[var(--brand-primary)] px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-[var(--brand-primary-hover)] focus:outline-none focus:ring-4 focus:ring-blue-200">{{ $t('Send reset link') }}</button>
            </form>

            <p class="mt-6 text-center text-sm"><a href="/login" class="font-semibold text-[var(--brand-primary)] hover:underline">{{ $t('Back to sign in') }}</a></p>
        </div>
    </section>
</template>
