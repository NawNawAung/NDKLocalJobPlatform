<script setup>
import { onMounted, ref } from 'vue';
import { apiErrorMessage } from '../formErrors.js';

const savedJobs = ref([]);
const loading = ref(false);
const error = ref('');
const actionError = ref('');
const notice = ref('');
const removingJobId = ref(null);

function listingStatus(savedJob) {
    if (savedJob.available) return 'Open';
    if (savedJob.job?.status === 'closed') return 'Closed';
    if (savedJob.job?.status === 'paused') return 'Paused';
    return 'Unavailable';
}

function applicationStatusClass(status) {
    if (['offered', 'hired'].includes(status)) return 'bg-emerald-50 text-emerald-800';
    if (['rejected', 'withdrawn'].includes(status)) return 'bg-red-50 text-red-800';
    if (['shortlisted', 'interview'].includes(status)) return 'bg-violet-50 text-violet-800';
    return 'bg-blue-50 text-blue-800';
}

async function loadSavedJobs() {
    loading.value = true;
    error.value = '';
    try {
        const { data } = await window.axios.get('/api/job-seeker/saved-jobs', { authPromptContext: 'profile' });
        savedJobs.value = data.saved_jobs ?? [];
    } catch (exception) {
        error.value = apiErrorMessage(exception, 'Could not load saved jobs. Please try again.');
    } finally {
        loading.value = false;
    }
}

async function removeSavedJob(savedJob) {
    if (removingJobId.value !== null) return;

    removingJobId.value = savedJob.job_id;
    actionError.value = '';
    notice.value = '';
    try {
        await window.axios.delete(`/api/jobs/${encodeURIComponent(savedJob.job_id)}/save`, { authPromptContext: 'profile' });
        savedJobs.value = savedJobs.value.filter((item) => item.job_id !== savedJob.job_id);
        notice.value = 'Saved job removed.';
    } catch (exception) {
        actionError.value = apiErrorMessage(exception, 'Could not remove this saved job. Please try again.');
    } finally {
        removingJobId.value = null;
    }
}

onMounted(loadSavedJobs);
</script>

<template>
    <main class="min-h-[60vh] bg-slate-50 px-4 py-8 sm:px-8 sm:py-12">
        <div class="mx-auto max-w-6xl">
            <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">{{ $t('Saved jobs') }}</h1>
                    <p class="mt-2 text-sm text-slate-600">{{ $t('Keep track of jobs you bookmarked and remove ones you no longer want.') }}</p>
                </div>
                <a href="/profile" class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                    <i class="ti ti-arrow-left" aria-hidden="true" />{{ $t('Back to profile') }}
                </a>
            </header>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8" aria-label="Saved jobs list">
                <div class="mb-4 flex justify-end">
                    <a href="/jobs" class="text-sm font-semibold text-[var(--brand-primary)] hover:underline">{{ $t('Browse jobs') }}</a>
                </div>
                <p v-if="notice" class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status" aria-live="polite">{{ $t(notice) }}</p>
                <p v-if="actionError" class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $t(actionError) }}</p>
                <p v-if="loading" class="py-6 text-center text-sm text-slate-500" aria-live="polite">{{ $t('Loading saved jobs…') }}</p>
                <div v-else-if="error" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                    <p>{{ $t(error) }}</p>
                    <button type="button" class="mt-2 font-semibold underline" @click="loadSavedJobs">{{ $t('Retry') }}</button>
                </div>
                <div v-else-if="savedJobs.length" class="divide-y divide-slate-100">
                    <article v-for="savedJob in savedJobs" :key="savedJob.job_id" class="flex flex-wrap items-start justify-between gap-4 py-5 first:pt-1 last:pb-1">
                        <div class="min-w-0 flex-1">
                            <h2 class="font-semibold text-slate-900">{{ savedJob.job?.title ?? $t('Saved listing unavailable') }}</h2>
                            <p v-if="savedJob.job" class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-600">
                                <span class="inline-flex items-center gap-1.5"><i class="ti ti-building text-slate-400" aria-hidden="true" />{{ savedJob.job.company_name || $t('Employer') }}</span>
                                <span v-if="savedJob.job.location" class="inline-flex items-center gap-1.5"><i class="ti ti-map-pin text-slate-400" aria-hidden="true" />{{ savedJob.job.location }}</span>
                                <span v-if="savedJob.job.employment_type" class="capitalize">{{ savedJob.job.employment_type.replaceAll('_', ' ') }}</span>
                            </p>
                            <p v-if="savedJob.job && (savedJob.job.salary_min || savedJob.job.salary_max)" class="mt-1 text-sm font-medium text-slate-700">
                                <span v-if="savedJob.job.salary_min && savedJob.job.salary_max">{{ Number(savedJob.job.salary_min).toLocaleString() }} – {{ Number(savedJob.job.salary_max).toLocaleString() }}</span>
                                <span v-else-if="savedJob.job.salary_min">From {{ Number(savedJob.job.salary_min).toLocaleString() }}</span>
                                <span v-else>Up to {{ Number(savedJob.job.salary_max).toLocaleString() }}</span>
                                {{ savedJob.job.salary_currency || 'MMK' }}
                            </p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <span class="rounded-full px-3 py-1 text-xs font-semibold" :class="savedJob.available ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800'">
                                    {{ $t('Listing status') }}: {{ $t(listingStatus(savedJob)) }}
                                </span>
                                <span class="rounded-full px-3 py-1 text-xs font-semibold" :class="applicationStatusClass(savedJob.job?.application_status)">
                                    {{ $t('Application status') }}: {{ $t(savedJob.job?.application_status || 'Not applied') }}
                                </span>
                            </div>
                            <p v-if="savedJob.saved_at" class="mt-2 text-xs text-slate-500">{{ $t('Saved on') }} {{ new Date(savedJob.saved_at).toLocaleDateString() }}</p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <a v-if="savedJob.available && savedJob.job" :href="`/#details?job=${savedJob.job.id}`" class="inline-flex min-h-10 items-center rounded-lg border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-800 hover:bg-blue-50">{{ $t('View job') }}</a>
                            <button type="button" :disabled="removingJobId !== null" class="inline-flex min-h-10 items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:cursor-wait disabled:opacity-50" :aria-label="$t('Remove from saved jobs')" @click="removeSavedJob(savedJob)">
                                <i v-if="removingJobId === savedJob.job_id" class="ti ti-loader-2 animate-spin" aria-hidden="true" /><i v-else class="ti ti-bookmark-minus" aria-hidden="true" />{{ $t('Remove') }}
                            </button>
                        </div>
                    </article>
                </div>
                <div v-else class="rounded-xl bg-slate-50 px-4 py-8 text-center">
                    <p class="font-semibold text-slate-800">{{ $t('No saved jobs yet.') }}</p>
                    <p class="mt-1 text-sm text-slate-600">{{ $t('Save jobs from their details page and they will appear here.') }}</p>
                    <a href="/jobs" class="mt-4 inline-flex min-h-10 items-center rounded-lg bg-[var(--brand-primary)] px-4 py-2 text-sm font-semibold text-white hover:bg-[var(--brand-primary-hover)]">{{ $t('Browse jobs') }}</a>
                </div>
            </section>
        </div>
    </main>
</template>
