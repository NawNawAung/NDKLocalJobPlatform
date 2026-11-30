<script setup>
import { onMounted, ref } from 'vue';

const bootstrap = window.__AUTH_BOOTSTRAP__ ?? {};
const previewMode = bootstrap.page === 'talent-profile-preview';
const jobSeekerId = bootstrap.jobSeekerId;
const candidate = ref(null);
const loading = ref(false);
const downloading = ref(false);
const error = ref('');

function formatLabel(value) {
    const values = Array.isArray(value) ? value : [value];
    return values.filter(Boolean).map((item) => item.replaceAll('_', ' ').replace(/\b\w/g, letter => letter.toUpperCase())).join(', ');
}

function formatDate(value) {
    if (!value) return '';
    const date = new Date(`${value}T12:00:00`);
    return Number.isNaN(date.getTime()) ? '' : new Intl.DateTimeFormat(undefined, { month: 'short', year: 'numeric' }).format(date);
}

function experiencePeriod(experience) {
    const start = formatDate(experience.started_on);
    const end = experience.is_current ? 'Present' : formatDate(experience.ended_on);
    return [start, end].filter(Boolean).join(' – ');
}

async function loadProfile() {
    loading.value = true;
    error.value = '';
    try {
        const url = previewMode
            ? '/api/job-seeker/profile-preview'
            : `/api/employer/talent/${jobSeekerId}/profile`;
        const { data } = await window.axios.get(url, { authPromptContext: previewMode ? 'profile' : 'talent' });
        candidate.value = data.candidate;
    } catch (exception) {
        error.value = exception.response?.data?.message ?? 'This profile is unavailable or you do not have permission to view it.';
    } finally {
        loading.value = false;
    }
}

async function downloadCv() {
    if (!candidate.value?.cv_url || downloading.value) return;
    downloading.value = true;
    error.value = '';
    try {
        const { data } = await window.axios.get(candidate.value.cv_url, { responseType: 'blob', authPromptContext: 'talent' });
        const blobUrl = URL.createObjectURL(data);
        const link = document.createElement('a');
        link.href = blobUrl;
        link.download = `${candidate.value.name || 'candidate'}-resume`;
        link.click();
        URL.revokeObjectURL(blobUrl);
    } catch (exception) {
        error.value = exception.response?.data?.message ?? 'Could not download this CV.';
    } finally {
        downloading.value = false;
    }
}

onMounted(loadProfile);
</script>

<template>
    <section class="min-h-[70vh] bg-slate-50 px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-5xl">
            <a :href="previewMode ? '/profile' : '/#talent'" class="inline-flex items-center gap-1 text-sm font-semibold text-blue-800 hover:underline"><i class="ti ti-arrow-left" aria-hidden="true" />{{ previewMode ? 'Back to your profile' : 'Back to candidate search' }}</a>
            <div class="mb-6 mt-4">
                <h1 class="mt-1 text-3xl font-bold tracking-tight text-[var(--brand-ink)]">{{ previewMode ? 'Profile preview' : 'Candidate profile' }}</h1>
            </div>

            <div v-if="previewMode" class="mb-4 flex items-start gap-3 rounded-xl border border-blue-100 bg-blue-50 p-4 text-sm leading-6 text-blue-950"><i class="ti ti-info-circle mt-0.5 shrink-0 text-lg" aria-hidden="true" /><p>This preview uses your saved profile information. Save any edits before refreshing. Employers can find your profile in Talent Search when Employer candidate search is enabled.</p></div>
            <div v-if="loading" class="rounded-2xl border border-slate-200 bg-white p-10 text-center text-sm text-slate-500">Loading candidate profile…</div>
            <div v-else-if="error && !candidate" class="rounded-2xl border border-slate-200 bg-white p-10 text-center">
                <i class="ti ti-user-x text-4xl text-slate-300" aria-hidden="true" />
                <p class="mt-3 text-sm text-slate-600">{{ error }}</p>
                <button type="button" class="mt-4 text-sm font-semibold text-blue-800 hover:underline" @click="loadProfile">Try again</button>
            </div>

            <template v-else-if="candidate">
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
                    <header class="flex flex-wrap items-start justify-between gap-5">
                        <div class="flex min-w-0 items-center gap-4">
                            <img v-if="candidate.profile_photo_url" :src="candidate.profile_photo_url" alt="" class="h-16 w-16 shrink-0 rounded-full object-cover">
                            <span v-else class="grid h-16 w-16 shrink-0 place-items-center rounded-full bg-blue-100 text-xl font-bold text-blue-900">{{ candidate.name?.slice(0, 1)?.toUpperCase() || '?' }}</span>
                            <div class="min-w-0">
                                <h2 class="break-words text-2xl font-bold text-slate-950">{{ candidate.name }}</h2>
                                <p class="mt-1 text-lg font-medium text-blue-800">{{ candidate.title || 'Professional title not provided' }}</p>
                                <p class="mt-2 flex flex-wrap gap-x-4 gap-y-2 text-sm text-slate-600">
                                    <span v-if="candidate.location" class="inline-flex items-center gap-1.5"><i class="ti ti-map-pin" aria-hidden="true" />{{ candidate.location }}</span>
                                    <span v-if="candidate.experience !== null" class="inline-flex items-center gap-1.5"><i class="ti ti-briefcase" aria-hidden="true" />{{ candidate.experience }} {{ Number(candidate.experience) === 1 ? 'year' : 'years' }} of experience</span>
                                    <span v-if="candidate.availability" class="inline-flex items-center gap-1.5"><i class="ti ti-calendar-check" aria-hidden="true" />{{ formatLabel(candidate.availability) }}</span>
                                </p>
                            </div>
                        </div>
                        <button v-if="candidate.cv_url" type="button" :disabled="downloading" class="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50" @click="downloadCv"><i :class="downloading ? 'ti ti-loader-2 animate-spin' : 'ti ti-download'" aria-hidden="true" />{{ downloading ? 'Preparing CV…' : 'Download CV' }}</button>
                    </header>

                    <div class="mt-5 flex flex-wrap gap-x-4 gap-y-2 border-t border-slate-100 pt-4 text-sm">
                        <a v-if="candidate.email" :href="`mailto:${candidate.email}`" class="inline-flex items-center gap-1.5 font-medium text-blue-800 hover:underline"><i class="ti ti-mail" aria-hidden="true" />{{ candidate.email }}</a>
                        <a v-if="candidate.portfolio_url" :href="candidate.portfolio_url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 font-medium text-blue-800 hover:underline"><i class="ti ti-link" aria-hidden="true" />Portfolio</a>
                        <template v-for="(url, platform) in candidate.social_links" :key="platform">
                            <a v-if="url" :href="url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 font-medium capitalize text-blue-800 hover:underline"><i class="ti ti-external-link" aria-hidden="true" />{{ platform === 'x' ? 'X' : platform }}</a>
                        </template>
                    </div>

                    <section v-if="candidate.bio" class="mt-6">
                        <h3 class="text-base font-bold text-slate-900">About</h3>
                        <p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-600">{{ candidate.bio }}</p>
                    </section>

                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        <section v-if="candidate.hard_skills?.length" class="rounded-xl border border-blue-100 bg-blue-50/40 p-4" aria-labelledby="hard-skills-title">
                            <h3 id="hard-skills-title" class="font-bold text-slate-900">Hard skills</h3>
                            <div class="mt-3 flex flex-wrap gap-2"><span v-for="skill in candidate.hard_skills" :key="skill" class="rounded-full bg-white px-3 py-1.5 text-sm font-medium text-blue-900 ring-1 ring-blue-100">{{ skill }}</span></div>
                        </section>
                        <section v-if="candidate.soft_skills?.length" class="rounded-xl border border-emerald-100 bg-emerald-50/40 p-4" aria-labelledby="soft-skills-title">
                            <h3 id="soft-skills-title" class="font-bold text-slate-900">Soft skills</h3>
                            <div class="mt-3 flex flex-wrap gap-2"><span v-for="skill in candidate.soft_skills" :key="skill" class="rounded-full bg-white px-3 py-1.5 text-sm font-medium text-emerald-900 ring-1 ring-emerald-100">{{ skill }}</span></div>
                        </section>
                        <section v-if="candidate.other_skills?.length" class="rounded-xl border border-slate-200 bg-slate-50 p-4" aria-labelledby="other-skills-title">
                            <h3 id="other-skills-title" class="font-bold text-slate-900">Additional skills</h3>
                            <div class="mt-3 flex flex-wrap gap-2"><span v-for="skill in candidate.other_skills" :key="skill" class="rounded-full bg-white px-3 py-1.5 text-sm text-slate-700 ring-1 ring-slate-200">{{ skill }}</span></div>
                        </section>
                        <section v-if="candidate.languages?.length" class="rounded-xl border border-slate-200 bg-white p-4" aria-labelledby="languages-title">
                            <h3 id="languages-title" class="font-bold text-slate-900">Languages</h3>
                            <div class="mt-3 flex flex-wrap gap-2"><span v-for="language in candidate.languages" :key="language" class="rounded-full bg-slate-100 px-3 py-1.5 text-sm text-slate-700">{{ language }}</span></div>
                        </section>
                    </div>

                    <section v-if="candidate.experiences?.length" class="mt-7 border-t border-slate-100 pt-5">
                        <h3 class="text-lg font-bold text-slate-900">Work experience</h3>
                        <div class="mt-4 space-y-5">
                            <article v-for="(experience, index) in candidate.experiences" :key="`${experience.job_title}-${index}`" class="border-l-2 border-blue-100 pl-4">
                                <h4 class="font-semibold text-slate-900">{{ experience.job_title }}</h4>
                                <p class="mt-0.5 text-sm text-slate-700">{{ experience.employer_name }}<span v-if="experience.location"> · {{ experience.location }}</span></p>
                                <p v-if="experiencePeriod(experience)" class="mt-1 text-xs text-slate-500">{{ experiencePeriod(experience) }}</p>
                                <p v-if="experience.description" class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-600">{{ experience.description }}</p>
                            </article>
                        </div>
                    </section>

                    <section v-if="candidate.educations?.length" class="mt-7 border-t border-slate-100 pt-5">
                        <h3 class="text-lg font-bold text-slate-900">Education</h3>
                        <div class="mt-4 space-y-4">
                            <article v-for="(education, index) in candidate.educations" :key="`${education.institution}-${index}`">
                                <h4 class="font-semibold text-slate-900">{{ education.institution }}</h4>
                                <p v-if="education.qualification || education.field_of_study" class="mt-0.5 text-sm text-slate-700">{{ [education.qualification, education.field_of_study].filter(Boolean).join(' · ') }}</p>
                                <p v-if="education.started_year || education.graduated_year" class="mt-1 text-xs text-slate-500">{{ education.started_year || '—' }}–{{ education.graduated_year || 'Present' }}</p>
                                <p v-if="education.description" class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-600">{{ education.description }}</p>
                            </article>
                        </div>
                    </section>

                    <section v-if="candidate.desired_job_titles?.length || candidate.employment_types?.length || candidate.work_modes?.length" class="mt-7 border-t border-slate-100 pt-5">
                        <h3 class="text-lg font-bold text-slate-900">Job preferences</h3>
                        <dl class="mt-3 grid gap-4 text-sm sm:grid-cols-3">
                            <div v-if="candidate.desired_job_titles?.length"><dt class="font-medium text-slate-500">Desired roles</dt><dd class="mt-1 text-slate-800">{{ candidate.desired_job_titles.join(', ') }}</dd></div>
                            <div v-if="candidate.employment_types?.length"><dt class="font-medium text-slate-500">Employment type</dt><dd class="mt-1 text-slate-800">{{ formatLabel(candidate.employment_types) }}</dd></div>
                            <div v-if="candidate.work_modes?.length"><dt class="font-medium text-slate-500">Work mode</dt><dd class="mt-1 text-slate-800">{{ formatLabel(candidate.work_modes) }}</dd></div>
                        </dl>
                    </section>
                </article>
            </template>
        </div>
    </section>
</template>
