<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { apiErrorMessage, apiFieldErrors, isValidUrl } from '../formErrors.js';
import ConfirmationDialog from '../components/ConfirmationDialog.vue';
import { useConfirmation } from '../useConfirmation.js';

const loading = ref(true);
const saving = ref(false);
const error = ref('');
const notice = ref('');
const profileEditing = ref(window.location.hash.includes('editProfile=1'));
const dashboard = ref({ profile: {}, stats: {}, jobs: [], recent_applicants: [], upcoming_interviews: [] });
const profileForm = reactive({ name: '', email: '', company_name: '', company_description: '', location: '', website_url: '', social_links: { linkedin: '', github: '', facebook: '', instagram: '', x: '' } });
const profileFieldErrors = reactive({});
const { confirmation, askConfirmation, resolveConfirmation } = useConfirmation();
const jobs = computed(() => dashboard.value.jobs ?? []);

function applyProfile(profile) { Object.assign(profileForm, profile, { social_links: { linkedin: '', github: '', facebook: '', instagram: '', x: '', ...(profile.social_links ?? {}) } }); }
function formatDate(value) {
    if (!value) return '—';
    return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' }).format(new Date(value));
}
function formatStatus(status) { return status?.replaceAll('_', ' ') ?? 'unknown'; }

async function loadDashboard() {
    loading.value = true;
    error.value = '';
    try {
        const { data } = await window.axios.get('/api/employer/dashboard', { authPromptContext: 'dashboard' });
        dashboard.value = data;
        applyProfile(data.profile ?? {});
    } catch (exception) {
        if (exception.response?.status !== 401) error.value = exception.response?.status === 403
            ? 'This dashboard is available to employer accounts.'
            : 'Could not load your employer workspace. Please refresh and try again.';
    } finally { loading.value = false; }
}

async function saveProfile() {
    saving.value = true;
    error.value = '';
    notice.value = '';
    Object.keys(profileFieldErrors).forEach((key) => delete profileFieldErrors[key]);
    if (!profileForm.name.trim()) profileFieldErrors.name = ['Please enter your name.'];
    if (!profileForm.company_name.trim()) profileFieldErrors.company_name = ['Please enter your company name.'];
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(profileForm.email.trim())) profileFieldErrors.email = ['Enter a valid email address, such as name@company.com.'];
    if (profileForm.website_url && !isValidUrl(profileForm.website_url)) profileFieldErrors.website_url = ['Enter a valid website URL beginning with http:// or https://.'];
    if (Object.keys(profileFieldErrors).length) {
        saving.value = false;
        error.value = 'Please review the highlighted fields.';
        return;
    }
    try {
        await window.axios.patch('/api/employer/profile', profileForm, { authPromptContext: 'dashboard' });
        dashboard.value.profile = { ...profileForm, social_links: { ...profileForm.social_links }, is_verified: dashboard.value.profile.is_verified };
        profileEditing.value = false;
        notice.value = 'Company profile saved.';
    } catch (exception) {
        if (exception.response?.status !== 401) {
            Object.assign(profileFieldErrors, apiFieldErrors(exception));
            error.value = apiErrorMessage(exception, 'Unable to save your company profile. Please try again.');
        }
    } finally { saving.value = false; }
}

async function requestVerification() {
    if (!await askConfirmation({
        title: 'Request company verification?',
        message: 'Your company details will be sent to the platform team for review. You can continue managing your jobs while the request is pending.',
        confirmLabel: 'Send verification request',
    })) return;
    saving.value = true; error.value = ''; notice.value = '';
    try {
        const { data } = await window.axios.post('/api/employer/verification', {}, { authPromptContext: 'dashboard' });
        dashboard.value.profile.verification_status = 'pending';
        notice.value = data.message;
    } catch (exception) { if (exception.response?.status !== 401) error.value = exception.response?.data?.message ?? 'Could not submit the verification request.'; }
    finally { saving.value = false; }
}

async function updateJob(job, status) {
    const action = status === 'closed' ? 'close' : status === 'paused' ? 'pause' : 'resume';
    const descriptions = {
        close: `“${job.title}” will stop accepting applications and will no longer appear as an active listing.`,
        pause: `“${job.title}” will be hidden from job seekers until you resume it.`,
        resume: `“${job.title}” will become visible and accept applications again.`,
    };
    if (!await askConfirmation({
        title: `${action[0].toUpperCase()}${action.slice(1)} this job listing?`,
        message: descriptions[action],
        confirmLabel: `${action[0].toUpperCase()}${action.slice(1)} listing`,
        danger: status === 'closed',
    })) return;
    error.value = '';
    try {
        await window.axios.patch(`/api/employer/jobs/${job.id}`, { status }, { authPromptContext: 'dashboard' });
        notice.value = `${job.title} is now ${status}.`;
        await loadDashboard();
    } catch (exception) { if (exception.response?.status !== 401) error.value = exception.response?.data?.message ?? 'Could not update this job.'; }
}

async function deleteJob(job) {
    if (!await askConfirmation({
        title: 'Delete this job listing?',
        message: `“${job.title}” and its listing details will be removed from your dashboard. This cannot be undone.`,
        confirmLabel: 'Delete listing',
        danger: true,
    })) return;
    try {
        await window.axios.delete(`/api/employer/jobs/${job.id}`);
        notice.value = 'Job listing removed.';
        await loadDashboard();
    } catch (exception) { error.value = exception.response?.data?.message ?? 'Could not remove this job.'; }
}

function editJob(job) {
    window.__employerJobDraft = job;
    window.location.hash = 'post-job';
}

onMounted(loadDashboard);
</script>

<template>
    <section class="min-h-[70vh] bg-slate-50 px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <div class="mb-7 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold text-[var(--brand-primary)]">{{ $t('Employer workspace') }}</p>
                    <div class="mt-1 flex flex-wrap items-center gap-2"><h1 class="text-3xl font-bold tracking-tight text-[var(--brand-ink)]">{{ dashboard.profile.company_name || $t('Your company') }}</h1><span v-if="dashboard.profile.is_verified" class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-800"><i class="ti ti-circle-check" aria-hidden="true" /> {{ $t('Verified employer') }}</span></div>
                    <p class="mt-1 text-sm text-slate-600">{{ [dashboard.profile.location, dashboard.profile.township, dashboard.profile.region].filter(Boolean).join(' · ') || $t('Add your company location') }}</p>
                </div>
                <a href="/#post-job" class="inline-flex items-center gap-2 rounded-lg bg-[var(--brand-primary)] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[var(--brand-primary-hover)]"><i class="ti ti-plus" aria-hidden="true" /> {{ $t('Post a job') }}</a>
            </div>

            <p v-if="error" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $t(error) }}</p>
            <section v-if="!loading && !dashboard.profile.is_verified" class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-blue-100 bg-white p-4 shadow-sm"><div><p class="font-semibold text-slate-900">{{ $t('Company verification') }}</p><p class="mt-1 text-sm text-slate-600">{{ dashboard.profile.verification_status === 'pending' ? $t('Your request is awaiting platform review.') : dashboard.profile.verification_status === 'rejected' ? $t('The previous request was not approved. Update company details before requesting another review.') : $t('Request a review to display a verified employer badge.') }}</p></div><button v-if="dashboard.profile.verification_status !== 'pending'" type="button" :disabled="saving" class="rounded-lg bg-[var(--brand-primary)] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[var(--brand-primary-hover)] disabled:opacity-50" @click="requestVerification">{{ $t('Request verification') }}</button><span v-else class="rounded-full bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800">{{ $t('Pending review') }}</span></section>
            <div v-if="loading" class="rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">{{ $t('Loading your dashboard…') }}</div>
            <template v-else>
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <article v-for="item in [
                        { label: 'Active jobs', value: dashboard.stats.active_jobs ?? 0, icon: 'ti-briefcase', tone: 'text-blue-800 bg-blue-50' },
                        { label: 'Applications', value: dashboard.stats.total_applications ?? 0, icon: 'ti-users', tone: 'text-indigo-800 bg-indigo-50' },
                        { label: 'In review', value: dashboard.stats.in_review ?? 0, icon: 'ti-clipboard-list', tone: 'text-amber-800 bg-amber-50' },
                        { label: 'Upcoming interviews', value: dashboard.stats.interviews_upcoming ?? 0, icon: 'ti-calendar-event', tone: 'text-emerald-800 bg-emerald-50' },
                    ]" :key="item.label" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div class="flex items-center justify-between"><span class="text-sm font-medium text-slate-600">{{ $t(item.label) }}</span><span class="grid h-9 w-9 place-items-center rounded-lg" :class="item.tone"><i :class="`ti ${item.icon}`" aria-hidden="true" /></span></div>
                        <p class="mt-4 text-3xl font-bold text-slate-900">{{ item.value }}</p>
                    </article>
                </div>

                        <section class="mt-5 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-blue-100 bg-white p-5 shadow-sm"><div><p class="text-xs font-bold uppercase tracking-wide text-blue-700">{{ dashboard.billing?.plan_name || $t('Free') }} {{ $t('plan') }}</p><h2 class="mt-1 font-semibold text-slate-950">{{ dashboard.billing?.active_job_limit < 0 ? $t('Unlimited') : dashboard.billing?.active_job_limit }} {{ $t('active job slots') }} · {{ dashboard.billing?.application_cv_limit < 0 ? $t('Unlimited') : dashboard.billing?.application_cv_limit ?? 0 }} {{ $t('application CV downloads per month') }}</h2><p class="mt-1 text-sm text-slate-600">{{ $t('Review plan limits, invoices, and one-time job promotions.') }}</p></div><div class="flex gap-2"><a href="/#talent" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">{{ $t('Search talent') }}</a><a href="/#billing" class="rounded-lg bg-[var(--brand-primary)] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[var(--brand-primary-hover)]">{{ $t('Plans & billing') }}</a></div></section>

                <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1.7fr)_minmax(300px,0.8fr)]">
                    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                            <div><h2 class="font-bold text-slate-900">{{ $t('Your job listings') }}</h2><p class="mt-0.5 text-sm text-slate-500">{{ $t('Manage publication status and review applicants.') }}</p></div>
                            <a href="/#pipeline" class="text-sm font-semibold text-[var(--brand-primary)] hover:underline">{{ $t('Candidate pipeline') }}</a>
                        </div>
                        <div v-if="jobs.length" class="divide-y divide-slate-100">
                            <article v-for="job in jobs" :key="job.id" class="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
                                <div class="min-w-0 flex-1"><h3 class="truncate font-semibold text-slate-900">{{ job.title }}</h3><p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-500"><span class="inline-flex items-center gap-1.5"><i class="ti ti-map-pin" aria-hidden="true"/>{{ [job.township, job.location].filter(Boolean).join(', ') }}</span><span class="inline-flex items-center gap-1.5"><i class="ti ti-briefcase" aria-hidden="true"/>{{ job.employment_type?.replaceAll('_', ' ') }}</span></p><p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500"><span class="inline-flex items-center gap-1"><i class="ti ti-users" aria-hidden="true"/>{{ job.applications_count }} {{ job.applications_count === 1 ? 'application' : 'applications' }}</span><span class="inline-flex items-center gap-1"><i class="ti ti-calendar-event" aria-hidden="true"/>Posted {{ formatDate(job.posted_at) }}</span><span v-if="job.application_deadline" class="inline-flex items-center gap-1"><i class="ti ti-calendar-x" aria-hidden="true"/>Expires {{ formatDate(job.application_deadline) }}</span></p></div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold capitalize" :class="job.is_expired ? 'bg-slate-100 text-slate-700' : job.status === 'published' ? 'bg-emerald-50 text-emerald-800' : job.status === 'paused' ? 'bg-amber-50 text-amber-800' : 'bg-slate-100 text-slate-700'">{{ $t(job.is_expired ? 'Expired' : job.status) }}</span>
                                    <a href="/#pipeline" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">{{ $t('Applicants') }}</a>
                                    <button type="button" class="rounded-lg px-2 py-2 text-xs font-semibold text-blue-800 hover:bg-blue-50" @click="editJob(job)">{{ $t('Edit') }}</button>
                                    <button v-if="job.status === 'published'" type="button" class="rounded-lg px-2 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-50" @click="updateJob(job, 'paused')">{{ $t('Pause') }}</button>
                                    <button v-else-if="job.status === 'paused'" type="button" class="rounded-lg px-2 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-50" @click="updateJob(job, 'published')">{{ $t('Resume') }}</button>
                                    <button v-if="job.status !== 'closed'" type="button" class="rounded-lg px-2 py-2 text-xs font-semibold text-red-700 hover:bg-red-50" @click="updateJob(job, 'closed')">{{ $t('Close') }}</button>
                                    <button type="button" class="rounded-lg px-2 py-2 text-xs font-semibold text-slate-500 hover:bg-slate-100" :aria-label="$t('Delete listing')" @click="deleteJob(job)"><i class="ti ti-trash" aria-hidden="true" /></button>
                                </div>
                            </article>
                        </div>
                        <div v-else class="px-5 py-12 text-center"><i class="ti ti-briefcase mx-auto text-3xl text-slate-300" aria-hidden="true" /><p class="mt-2 font-semibold text-slate-800">{{ $t('No job listings yet') }}</p><p class="mt-1 text-sm text-slate-500">{{ $t('Publish your first opening to start receiving applications.') }}</p><a href="/#post-job" class="mt-4 inline-flex rounded-lg bg-[var(--brand-primary)] px-4 py-2 text-sm font-semibold text-white">{{ $t('Create a job') }}</a></div>
                    </section>

                    <div class="space-y-6">
                        <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4"><div><h2 class="font-bold text-slate-900">Company profile</h2><p class="mt-0.5 text-sm text-slate-500">Information job seekers see.</p></div><button type="button" class="text-sm font-semibold text-[var(--brand-primary)] hover:underline" @click="profileEditing = !profileEditing">{{ profileEditing ? 'Cancel' : 'Edit' }}</button></div>
                            <form v-if="profileEditing" novalidate class="space-y-3 p-5" @submit.prevent="saveProfile">
                                <label class="block text-xs font-semibold text-slate-700">Contact name<input v-model="profileForm.name" required maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-100 px-3.5" :class="{ 'field-invalid': profileFieldErrors.name }" :aria-invalid="Boolean(profileFieldErrors.name)" @input="delete profileFieldErrors.name"><span v-if="profileFieldErrors.name" class="field-error">{{ profileFieldErrors.name[0] }}</span></label>
                                <label class="block text-xs font-semibold text-slate-700">Contact email<input v-model="profileForm.email" required type="email" maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-100 px-3.5" :class="{ 'field-invalid': profileFieldErrors.email }" :aria-invalid="Boolean(profileFieldErrors.email)" @input="delete profileFieldErrors.email"><span v-if="profileFieldErrors.email" class="field-error">{{ profileFieldErrors.email[0] }}</span></label>
                                <label class="block text-xs font-semibold text-slate-700">Company name<input v-model="profileForm.company_name" required maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-100 px-3.5" :class="{ 'field-invalid': profileFieldErrors.company_name }" :aria-invalid="Boolean(profileFieldErrors.company_name)" @input="delete profileFieldErrors.company_name"><span v-if="profileFieldErrors.company_name" class="field-error">{{ profileFieldErrors.company_name[0] }}</span></label>
                                <label class="block text-xs font-semibold text-slate-700">Company location<input v-model="profileForm.location" maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-100 px-3.5"></label>
                                <label class="block text-xs font-semibold text-slate-700">Company website<input v-model="profileForm.website_url" type="url" maxlength="2048" placeholder="https://example.com" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-100 px-3.5" :class="{ 'field-invalid': profileFieldErrors.website_url }" :aria-invalid="Boolean(profileFieldErrors.website_url)" @input="delete profileFieldErrors.website_url"><span v-if="profileFieldErrors.website_url" class="field-error">{{ profileFieldErrors.website_url[0] }}</span></label>
                                <label class="block text-xs font-semibold text-slate-700">Company description<textarea v-model="profileForm.company_description" rows="3" maxlength="5000" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-100 px-3.5" /></label>
                                <fieldset class="space-y-3 border-t border-slate-100 pt-3"><legend class="text-xs font-semibold text-slate-700">Social profiles <span class="font-normal text-slate-500">(optional)</span></legend><label v-for="platform in ['linkedin', 'github', 'facebook', 'instagram', 'x']" :key="platform" class="block text-xs font-medium capitalize text-slate-600">{{ platform === 'x' ? 'X' : platform }}<input v-model="profileForm.social_links[platform]" type="url" maxlength="2048" :placeholder="'https://' + (platform === 'x' ? 'x.com' : platform + '.com') + '/your-company'" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal text-slate-900 outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-100 px-3.5 py-3"></label></fieldset>
                                <button :disabled="saving" class="w-full rounded-lg bg-[var(--brand-primary)] px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-60">{{ saving ? 'Saving…' : 'Save profile' }}</button>
                            </form>
                            <dl v-else class="space-y-4 p-5 text-sm"><div><dt class="inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-slate-500"><i class="ti ti-user" aria-hidden="true"/>Account contact</dt><dd class="mt-1 font-medium text-slate-900">{{ dashboard.profile.name || '—' }}</dd><dd class="inline-flex items-center gap-1.5 text-slate-600"><i class="ti ti-mail text-slate-400" aria-hidden="true"/>{{ dashboard.profile.email || '—' }}</dd></div><div><dt class="inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-slate-500"><i class="ti ti-building" aria-hidden="true"/>Company</dt><dd class="mt-1 font-medium text-slate-900">{{ dashboard.profile.company_name || '—' }}</dd><dd class="mt-1 inline-flex items-center gap-1.5 text-slate-600"><i class="ti ti-map-pin text-slate-400" aria-hidden="true"/>{{ [dashboard.profile.location, dashboard.profile.township, dashboard.profile.region].filter(Boolean).join(', ') || 'Location not provided' }}</dd><dd class="mt-2 whitespace-pre-line leading-5 text-slate-600">{{ dashboard.profile.company_description || 'Add a company description to help candidates understand your organization.' }}</dd><a v-if="dashboard.profile.website_url" :href="dashboard.profile.website_url" target="_blank" rel="noopener noreferrer" class="mt-3 inline-flex items-center gap-1.5 font-semibold text-blue-800 hover:underline"><i class="ti ti-world" aria-hidden="true"/>Company website</a><div v-if="Object.values(dashboard.profile.social_links ?? {}).some(Boolean)" class="mt-3 flex flex-wrap gap-3"><template v-for="(url, platform) in dashboard.profile.social_links" :key="platform"><a v-if="url" :href="url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 font-medium capitalize text-blue-800 hover:underline"><i class="ti ti-link" aria-hidden="true"/>{{ platform === 'x' ? 'X' : platform }}</a></template></div></div></dl>
                        </section>

                        <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4"><div><h2 class="font-bold text-slate-900">Recent applicants</h2><p class="mt-0.5 text-sm text-slate-500">Latest applications to your jobs.</p></div><a href="/#pipeline" class="text-sm font-semibold text-[var(--brand-primary)]">View all</a></div>
                            <div v-if="dashboard.recent_applicants?.length" class="divide-y divide-slate-100"><div v-for="applicant in dashboard.recent_applicants" :key="applicant.id" class="flex items-center justify-between gap-3 px-5 py-3"><div class="min-w-0"><p class="truncate text-sm font-semibold text-slate-900">{{ applicant.name }}</p><p class="truncate text-xs text-slate-500">{{ applicant.professional_title || 'Title not provided' }} · {{ applicant.job_title }}</p></div><span class="shrink-0 rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold capitalize text-blue-800">{{ formatStatus(applicant.status) }}</span></div></div>
                            <p v-else class="px-5 py-8 text-center text-sm text-slate-500">Applications will appear here when candidates apply.</p>
                        </section>

                        <section class="rounded-xl border border-slate-200 bg-white shadow-sm"><div class="border-b border-slate-100 px-5 py-4"><h2 class="font-bold text-slate-900">Upcoming interviews</h2></div><div v-if="dashboard.upcoming_interviews?.length" class="divide-y divide-slate-100"><div v-for="interview in dashboard.upcoming_interviews" :key="interview.id" class="flex items-start gap-3 px-5 py-3"><span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-blue-50 text-blue-800"><i class="ti ti-calendar-event" aria-hidden="true" /></span><div><p class="text-sm font-semibold text-slate-900">{{ interview.candidate_name }} · {{ interview.job_title }}</p><p class="mt-1 text-xs text-slate-500">{{ formatDate(interview.interview_at) }} · {{ interview.type }}</p></div></div></div><p v-else class="px-5 py-6 text-sm text-slate-500">No upcoming interviews scheduled.</p></section>
                    </div>
                </div>
            </template>
        </div>
    </section>
    <ConfirmationDialog :confirmation="confirmation" :busy="saving" @confirm="resolveConfirmation(true)" @cancel="resolveConfirmation(false)" />
</template>
