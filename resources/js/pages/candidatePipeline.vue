<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import InterviewSchedulerModal from '../components/modal.vue';
import ConfirmationDialog from '../components/ConfirmationDialog.vue';
import { useConfirmation } from '../useConfirmation.js';

const loading = ref(true);
const error = ref('');
const upgradeRequired = ref(false);
const notice = ref('');
const applications = ref([]);
const jobs = ref([]);
const search = ref('');
const jobFilter = ref('');
const statusFilter = ref('');
const scheduleFor = ref(null);
const scheduleSaving = ref(false);
const scheduleError = ref('');
const { confirmation, askConfirmation, resolveConfirmation } = useConfirmation();
const downloadingApplication = ref(null);
const statuses = ['submitted', 'reviewing', 'shortlisted', 'interview', 'offered', 'hired', 'rejected'];
const updateStatuses = statuses.filter((status) => status !== 'submitted');
let searchTimer;
const countLabel = computed(() => `${applications.value.length} ${applications.value.length === 1 ? 'candidate' : 'candidates'}`);

async function loadCandidates() {
    loading.value = true;
    error.value = '';
    try {
        const { data } = await window.axios.get('/api/employer/candidates', { params: { search: search.value.trim() || undefined, job_id: jobFilter.value || undefined, status: statusFilter.value || undefined }, authPromptContext: 'applications' });
        applications.value = data.applications?.data ?? [];
        jobs.value = data.jobs ?? [];
    } catch (exception) {
        if (exception.response?.status !== 401) error.value = exception.response?.status === 403 ? 'Candidate pipeline is available to employer accounts.' : 'Could not load candidates. Please try again.';
    } finally { loading.value = false; }
}

async function updateStatus(application, status, selectElement) {
    const label = status.replaceAll('_', ' ');
    const message = status === 'rejected'
        ? `${application.candidate.name} will be marked as rejected for “${application.job_title}”. This updates the candidate's application status.`
        : status === 'hired'
            ? `${application.candidate.name} will be marked as hired for “${application.job_title}”.`
            : `Move ${application.candidate.name} to “${label}” for “${application.job_title}”? This updates the candidate's application status.`;
    if (!await askConfirmation({
        title: `Move candidate to ${label}?`,
        message,
        confirmLabel: `Move to ${label}`,
        danger: status === 'rejected',
    })) {
        selectElement.value = application.status;
        return;
    }
    error.value = '';
    try {
        await window.axios.patch(`/api/employer/applications/${application.id}`, { status }, { authPromptContext: 'applications' });
        application.status = status;
        notice.value = `Application moved to ${status.replaceAll('_', ' ')}.`;
    } catch (exception) { selectElement.value = application.status; if (exception.response?.status !== 401) error.value = exception.response?.data?.message ?? 'Could not update the application.'; }
}

async function messageCandidate(application) {
    error.value = '';
    try {
        const { data } = await window.axios.post(`/api/applications/${application.id}/conversation`, {}, { authPromptContext: 'messages' });
        window.__pendingConversationId = data.conversation.id;
        window.location.hash = 'messages';
    } catch (exception) { if (exception.response?.status !== 401) error.value = exception.response?.data?.message ?? 'Could not open a conversation.'; }
}

async function reportCandidate(application) {
    const details = window.prompt('Briefly explain why this candidate account should be reviewed.');
    if (details === null) return;
    if (!await askConfirmation({
        title: 'Submit this candidate report?',
        message: `Your report about ${application.candidate.name} will be sent to platform administrators for review.`,
        details: details.trim() ? [`Details: ${details.trim()}`] : [],
        confirmLabel: 'Submit report',
        danger: true,
    })) return;
    error.value = '';
    try {
        const { data } = await window.axios.post('/api/reports', { target_type: 'user', target_id: application.candidate.user_id, reason: 'other', details: details.trim() || null });
        notice.value = data.message;
    } catch (exception) { error.value = exception.response?.data?.message ?? 'Could not submit this report.'; }
}

async function scheduleInterview(scheduleForm) {
    if (!scheduleFor.value) return;
    const application = scheduleFor.value;
    const details = [
        `Candidate: ${application.candidate.name}`,
        `Date and time: ${new Date(scheduleForm.interview_at).toLocaleString()}`,
        `Type: ${scheduleForm.interview_type.replaceAll('_', ' ')}`,
    ];
    if (scheduleForm.meeting_url) details.push(`Meeting link: ${scheduleForm.meeting_url}`);
    if (scheduleForm.notes) details.push(`Notes: ${scheduleForm.notes}`);
    if (!await askConfirmation({
        title: 'Schedule this interview?',
        message: 'The candidate will receive an in-platform notification with these interview details.',
        details,
        confirmLabel: 'Schedule interview',
    })) return;
    scheduleError.value = '';
    scheduleSaving.value = true;
    try {
        await window.axios.post(`/api/employer/applications/${application.id}/interviews`, scheduleForm, { authPromptContext: 'applications' });
        application.status = 'interview';
        notice.value = 'Interview scheduled and candidate status updated.';
        scheduleFor.value = null;
    } catch (exception) {
        if (exception.response?.status !== 401) scheduleError.value = exception.response?.data?.errors ? Object.values(exception.response.data.errors).flat().join(' ') : exception.response?.data?.message ?? 'Could not schedule the interview.';
    } finally { scheduleSaving.value = false; }
}

function openScheduler(application) {
    scheduleError.value = '';
    scheduleFor.value = application;
}

async function downloadCandidateCv(application) {
    error.value = '';
    upgradeRequired.value = false;
    downloadingApplication.value = application.id;
    try {
        const { data, headers } = await window.axios.get(`/api/employer/applications/${application.id}/resume`, { responseType: 'blob' });
        const blobUrl = URL.createObjectURL(data);
        const link = document.createElement('a');
        link.href = blobUrl;
        link.download = application.candidate.cv_name || `${application.candidate.name || 'candidate'}-cv`;
        link.click();
        URL.revokeObjectURL(blobUrl);
    } catch (exception) {
        let message = exception.response?.data?.message;
        if (!message && exception.response?.data instanceof Blob) {
            try { message = JSON.parse(await exception.response.data.text()).message; } catch { /* The response was not a JSON error. */ }
        }
        upgradeRequired.value = exception.response?.status === 403;
        error.value = message ?? 'Could not download this CV.';
    } finally { downloadingApplication.value = null; }
}

watch([jobFilter, statusFilter], loadCandidates);
watch(search, () => { clearTimeout(searchTimer); searchTimer = setTimeout(loadCandidates, 250); });
onMounted(loadCandidates);
onUnmounted(() => clearTimeout(searchTimer));
</script>

<template>
    <section class="min-h-[70vh] bg-slate-50 px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <div class="mb-7 flex flex-wrap items-end justify-between gap-4"><div><p class="text-sm font-semibold text-[var(--brand-primary)]">Recruiting</p><h1 class="mt-1 text-3xl font-bold tracking-tight text-[var(--brand-ink)]">Candidate pipeline</h1><p class="mt-2 text-sm text-slate-600">Review applicants to your job listings, update their stage, and contact them.</p></div><span class="rounded-full bg-blue-50 px-3 py-1.5 text-sm font-semibold text-blue-900">{{ countLabel }}</span></div>
            <a v-if="upgradeRequired" href="/#billing" class="mb-4 inline-flex rounded-lg border border-blue-200 bg-blue-50 px-4 py-2.5 text-sm font-semibold text-blue-900 hover:bg-blue-100">{{ $t('View plans') }}</a>
            <div class="mb-5 grid gap-3 rounded-xl border border-slate-200 bg-white p-4 md:grid-cols-[minmax(220px,1fr)_220px_190px]"><label class="relative"><span class="sr-only">Search applicants</span><i class="ti ti-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" aria-hidden="true"/><input v-model="search" type="search" placeholder="Search name or job title" class="filter-field !pl-9"></label><label><span class="sr-only">Filter by job</span><select v-model="jobFilter" class="filter-field"><option value="">All your jobs</option><option v-for="job in jobs" :key="job.id" :value="String(job.id)">{{ job.title }}</option></select></label><label><span class="sr-only">Filter by stage</span><select v-model="statusFilter" class="filter-field"><option value="">All stages</option><option v-for="status in statuses" :key="status" :value="status">{{ status.replaceAll('_', ' ') }}</option></select></label></div>

            <div v-if="loading" class="rounded-xl border border-slate-200 bg-white p-12 text-center text-sm text-slate-500">Loading applicants…</div>
            <div v-else-if="error && !applications.length" class="rounded-xl border border-slate-200 bg-white px-6 py-12 text-center"><i class="ti ti-users-off text-3xl text-slate-300" aria-hidden="true"/><h2 class="mt-2 font-semibold text-slate-900">Applicant data is unavailable</h2><button type="button" class="mt-3 text-sm font-semibold text-[var(--brand-primary)] hover:underline" @click="loadCandidates">Try again</button></div>
            <div v-else-if="applications.length" class="space-y-4">
                <article v-for="application in applications" :key="application.id" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex flex-wrap items-start justify-between gap-4"><div class="flex min-w-0 gap-3"><span class="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-blue-100 text-lg font-bold text-blue-900">{{ application.candidate.name?.slice(0, 1)?.toUpperCase() || '?' }}</span><div class="min-w-0"><h2 class="truncate text-lg font-bold text-slate-900">{{ application.candidate.name }}</h2><p class="mt-0.5 text-sm text-slate-700">{{ application.candidate.title || 'Professional title not provided' }}</p><p class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-500"><span class="inline-flex items-center gap-1"><i class="ti ti-briefcase" aria-hidden="true"/>{{ application.job_title }}</span><span class="inline-flex items-center gap-1"><i class="ti ti-map-pin" aria-hidden="true"/>{{ application.candidate.location || 'Location not provided' }}</span><span v-if="application.candidate.experience !== null" class="inline-flex items-center gap-1"><i class="ti ti-chart-bar" aria-hidden="true"/>{{ application.candidate.experience }} {{ Number(application.candidate.experience) === 1 ? 'year' : 'years' }} of experience</span></p><p class="mt-1 inline-flex items-center gap-1 text-xs text-slate-500"><i class="ti ti-calendar-event" aria-hidden="true"/>Applied {{ application.submitted_at ? new Date(application.submitted_at).toLocaleDateString() : '—' }}</p></div></div><label class="text-xs font-semibold text-slate-500">Application stage<select :value="application.status" class="mt-1 block rounded-lg border border-slate-300 bg-white px-3.5 py-3 text-sm font-semibold capitalize text-slate-800 focus:border-blue-500 focus:ring-4 focus:ring-blue-100" @change="updateStatus(application, $event.target.value, $event.target)"><option v-for="status in updateStatuses" :key="status" :value="status">{{ status.replaceAll('_', ' ') }}</option></select></label></div>
                    <div v-if="application.candidate.skills?.length" class="mt-4 flex flex-wrap gap-2"><span v-for="skill in application.candidate.skills" :key="skill" class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700"><i class="ti ti-tools" aria-hidden="true"/>{{ skill }}</span></div><p v-if="application.cover_letter" class="mt-4 whitespace-pre-line rounded-lg bg-slate-50 p-3 text-sm leading-6 text-slate-700">{{ application.cover_letter }}</p>
                    <div v-if="application.candidate.portfolio_url || Object.values(application.candidate.social_links ?? {}).some(Boolean)" class="mt-3 flex flex-wrap gap-3 text-sm"><a v-if="application.candidate.portfolio_url" :href="application.candidate.portfolio_url" target="_blank" rel="noopener noreferrer" class="font-semibold text-blue-800 hover:underline">Portfolio</a><template v-for="(url, platform) in application.candidate.social_links" :key="platform"><a v-if="url" :href="url" target="_blank" rel="noopener noreferrer" class="font-medium capitalize text-blue-800 hover:underline">{{ platform === 'x' ? 'X' : platform }}</a></template></div>
                    <div class="mt-5 flex flex-wrap gap-2 border-t border-slate-100 pt-4"><a :href="`/employer/talent/${application.candidate.id}`" class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-900 hover:bg-blue-50"><i class="ti ti-user" aria-hidden="true"/>View profile</a><button v-if="application.candidate.has_cv" type="button" :disabled="downloadingApplication === application.id" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50" @click="downloadCandidateCv(application)"><i :class="downloadingApplication === application.id ? 'ti ti-loader-2 animate-spin' : 'ti ti-download'" aria-hidden="true"/>{{ downloadingApplication === application.id ? 'Downloading…' : 'Download CV' }}</button><span v-else class="inline-flex items-center gap-1.5 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-500"><i class="ti ti-file-off" aria-hidden="true"/>No CV provided</span><button type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-900 hover:bg-blue-50" @click="messageCandidate(application)"><i class="ti ti-message" aria-hidden="true"/>Message candidate</button><button type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-[var(--brand-primary)] px-3 py-2 text-sm font-semibold text-white hover:bg-[var(--brand-primary-hover)]" @click="openScheduler(application)"><i class="ti ti-calendar-plus" aria-hidden="true"/>Schedule interview</button><button type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-amber-200 px-3 py-2 text-sm font-semibold text-amber-900 hover:bg-amber-50" @click="reportCandidate(application)"><i class="ti ti-flag" aria-hidden="true"/>Report account</button></div>
                </article>
            </div>
            <div v-else class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center"><i class="ti ti-users mx-auto text-4xl text-slate-300" aria-hidden="true"/><h2 class="mt-3 font-semibold text-slate-800">No matching applicants</h2><p class="mt-1 text-sm text-slate-500">Applications to your job listings will appear here.</p><a href="/#post-job" class="mt-4 inline-flex rounded-lg bg-[var(--brand-primary)] px-4 py-2.5 text-sm font-semibold text-white">Post a job</a></div>
        </div>

        <InterviewSchedulerModal :open="Boolean(scheduleFor)" :candidate-name="scheduleFor?.candidate.name ?? ''" :saving="scheduleSaving" :error-message="scheduleError" @close="scheduleFor = null" @submit="scheduleInterview" />
        <ConfirmationDialog :confirmation="confirmation" :busy="loading" @confirm="resolveConfirmation(true)" @cancel="resolveConfirmation(false)" />
    </section>
</template>

<style scoped>
@reference "../../css/app.css";
.filter-field { @apply w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-100; }
</style>
