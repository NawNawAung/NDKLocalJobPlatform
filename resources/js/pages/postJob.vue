<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { apiErrorMessage, apiFieldErrors } from '../formErrors.js';
import ConfirmationDialog from '../components/ConfirmationDialog.vue';
import { useConfirmation } from '../useConfirmation.js';

const saving = ref(false);
const error = ref('');
const notice = ref('');
const categories = ref([]);
const categoriesLoading = ref(true);
const upgradeRequired = ref(false);
const fieldErrors = reactive({});
const { confirmation, askConfirmation, resolveConfirmation } = useConfirmation();
const jobDraft = window.__employerJobDraft ?? null;
const editingId = ref(jobDraft?.id ?? null);
const bootstrap = window.__AUTH_BOOTSTRAP__ ?? {};
const regions = bootstrap.regions ?? [];
const form = reactive({
    title: '', category_id: '', category: '', region_id: '', township_id: '', location: '',
    employment_types: ['full_time'], experience_levels: [], work_modes: ['on_site'], salary_min: '', salary_max: '',
    application_deadline: '', description: '', requirements: '',
});
if (jobDraft) Object.assign(form, {
    title: jobDraft.title ?? '', category_id: jobDraft.category_id ? String(jobDraft.category_id) : '', category: jobDraft.category ?? '',
    region_id: jobDraft.region_id ? String(jobDraft.region_id) : '', township_id: jobDraft.township_id ? String(jobDraft.township_id) : '',
    location: jobDraft.location ?? '',
    employment_types: jobDraft.employment_types?.length ? jobDraft.employment_types : (jobDraft.employment_type ? [jobDraft.employment_type] : ['full_time']),
    experience_levels: jobDraft.experience_levels ?? (jobDraft.experience_level ? [jobDraft.experience_level] : []),
    work_modes: jobDraft.work_modes?.length ? jobDraft.work_modes : (jobDraft.work_mode ? [jobDraft.work_mode] : ['on_site']),
    salary_min: jobDraft.salary_min ?? '', salary_max: jobDraft.salary_max ?? '',
    application_deadline: jobDraft.application_deadline ?? '', description: jobDraft.description ?? '', requirements: jobDraft.requirements ?? '',
});
const townships = computed(() => regions.find((region) => String(region.id) === form.region_id)?.townships ?? []);
const remoteOnly = computed(() => form.work_modes.length === 1 && form.work_modes.includes('remote'));
watch(() => form.work_modes, (workModes) => {
    if (workModes.length === 1 && workModes.includes('remote')) {
        form.region_id = '';
        form.township_id = '';
    }
});
async function loadCategories() {
    categoriesLoading.value = true;
    try {
        const { data } = await window.axios.get('/api/job-categories');
        categories.value = data.categories ?? [];
        if (!form.category_id && form.category) form.category_id = String(categories.value.find((item) => item.name.toLowerCase() === form.category.toLowerCase())?.id ?? '');
    } catch { error.value = 'Job categories could not be loaded. Refresh and try again.'; }
    finally { categoriesLoading.value = false; }
}

async function publishJob() {
    error.value = '';
    notice.value = '';
    upgradeRequired.value = false;
    Object.keys(fieldErrors).forEach((key) => delete fieldErrors[key]);
    const payload = { ...form };
    payload.category_id = payload.category_id ? Number(payload.category_id) : null;
    if (payload.category_id) delete payload.category;
    if (!payload.title.trim()) fieldErrors.title = ['Please enter a job title.'];
    if (!payload.category_id) fieldErrors.category_id = ['Please select a job category.'];
    if (!remoteOnly.value) {
        if (!payload.region_id) fieldErrors.region_id = ['Please select a region or state.'];
        if (!payload.township_id) fieldErrors.township_id = ['Please select a township.'];
    }
    if (!payload.description.trim()) fieldErrors.description = ['Please enter a job description.'];
    if (Object.keys(fieldErrors).length) {
        saving.value = false;
        error.value = 'Please review the highlighted fields.';
        return;
    }
    if (!payload.employment_types.length) {
        saving.value = false;
        fieldErrors.employment_types = ['Please select at least one employment type.'];
        return;
    }
    if (!payload.work_modes.length) {
        saving.value = false;
        fieldErrors.work_modes = ['Please select at least one work mode.'];
        return;
    }
    for (const key of ['salary_min', 'salary_max']) payload[key] = payload[key] === '' ? null : Number(payload[key]);
    if (payload.salary_min != null && payload.salary_max != null && payload.salary_max < payload.salary_min) {
        fieldErrors.salary_max = ['Maximum salary cannot be less than minimum salary.'];
        return;
    }
    for (const key of ['experience_level', 'application_deadline', 'requirements']) if (!payload[key]) payload[key] = null;
    const location = remoteOnly.value ? 'Remote' : `${townships.value.find((township) => String(township.id) === form.township_id)?.name ?? ''}, ${regions.find((region) => String(region.id) === form.region_id)?.name ?? ''}`;
    if (!await askConfirmation({
        title: editingId.value ? 'Save changes to this job?' : 'Publish this job listing?',
        message: editingId.value
            ? `The public listing for “${form.title}” will be updated.`
            : `“${form.title}” will be published and visible to job seekers, who can apply for the role.`,
        details: [`Location: ${location}`, `Work mode: ${form.work_modes.map((mode) => mode.replaceAll('_', ' ')).join(', ')}`],
        confirmLabel: editingId.value ? 'Save listing' : 'Publish listing',
    })) return;
    saving.value = true;
    try {
        const { data } = editingId.value
            ? await window.axios.patch(`/api/employer/jobs/${editingId.value}`, payload)
            : await window.axios.post('/api/employer/jobs', payload);
        notice.value = data.message || (editingId.value ? 'Job updated.' : 'Your job is live.');
        delete window.__employerJobDraft;
        window.location.hash = 'dashboard';
    } catch (exception) {
        upgradeRequired.value = Boolean(exception.response?.data?.upgrade_required || exception.response?.status === 402);
        Object.assign(fieldErrors, apiFieldErrors(exception));
        error.value = apiErrorMessage(exception, 'Unable to publish this job. Please review the fields and try again.');
    } finally { saving.value = false; }
}

onMounted(loadCategories);
</script>

<template>
    <section class="min-h-[70vh] bg-slate-50 px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-3xl">
            <div class="mb-6"><a href="/#dashboard" class="inline-flex items-center gap-1 text-sm font-semibold text-[var(--brand-primary)] hover:underline"><i class="ti ti-arrow-left" aria-hidden="true" /> {{ $t('Employer dashboard') }}</a><p class="mt-5 text-sm font-semibold text-[var(--brand-primary)]">{{ $t('Hiring') }}</p><h1 class="mt-1 text-3xl font-bold tracking-tight text-[var(--brand-ink)]">{{ editingId ? $t('Edit job listing') : $t('Post a job') }}</h1><p class="mt-2 text-sm leading-6 text-slate-600">{{ $t('Share a clear description and requirements. Your published listing will be visible in job search.') }}</p></div>
            <form novalidate class="space-y-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8" @submit.prevent="publishJob">
                <p v-if="error" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $t(error) }}</p>
                <div v-if="upgradeRequired" class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-950"><p class="font-semibold">{{ $t('Your plan has reached its active job limit.') }}</p><a href="/#billing" class="mt-2 inline-flex font-semibold text-blue-800 underline">{{ $t('View plans and billing') }}</a></div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <label class="sm:col-span-2"><span class="form-label">{{ $t('Job title') }}</span><input v-model="form.title" required maxlength="255" :placeholder="$t('e.g. Senior Frontend Developer')" class="form-field" :class="{ 'field-invalid': fieldErrors.title }" :aria-invalid="Boolean(fieldErrors.title)" @input="delete fieldErrors.title"><p v-if="fieldErrors.title" class="field-error">{{ $t(fieldErrors.title[0]) }}</p></label>
                    <label><span class="form-label">{{ $t('Job category') }}</span><select v-model="form.category_id" required class="form-field" :class="{ 'field-invalid': fieldErrors.category_id }" :aria-invalid="Boolean(fieldErrors.category_id)" :disabled="categoriesLoading" @change="delete fieldErrors.category_id"><option value="" disabled>{{ categoriesLoading ? $t('Loading categories…') : $t('Select a category') }}</option><option v-for="category in categories" :key="category.id" :value="String(category.id)">{{ category.name }}</option></select><p v-if="fieldErrors.category_id" class="field-error">{{ $t(fieldErrors.category_id[0]) }}</p><span v-if="!categoriesLoading && !categories.length" class="mt-1 block text-xs text-red-700">{{ $t('No active categories are available. Contact the platform administrator.') }}</span></label>
                    <label><span class="form-label">{{ $t('Region or state') }}</span><select v-model="form.region_id" :required="!remoteOnly" :disabled="remoteOnly" class="form-field" :class="{ 'field-invalid': fieldErrors.region_id }" :aria-invalid="Boolean(fieldErrors.region_id)" @change="form.township_id = ''; delete fieldErrors.region_id"><option value="">{{ remoteOnly ? $t('Not required for remote jobs') : $t('Select a region or state') }}</option><option v-for="region in regions" :key="region.id" :value="String(region.id)">{{ region.name }} {{ $t(region.type === 'state' ? 'State' : region.type === 'union_territory' ? 'Union Territory' : 'Region') }}</option></select><p v-if="fieldErrors.region_id" class="field-error">{{ $t(fieldErrors.region_id[0]) }}</p></label>
                    <label><span class="form-label">{{ $t('Township') }}</span><select v-model="form.township_id" :required="!remoteOnly" :disabled="remoteOnly || !form.region_id || !townships.length" class="form-field" :class="{ 'field-invalid': fieldErrors.township_id }" :aria-invalid="Boolean(fieldErrors.township_id)" @change="delete fieldErrors.township_id"><option value="">{{ remoteOnly ? $t('Not required for remote jobs') : $t('Select a township') }}</option><option v-for="township in townships" :key="township.id" :value="String(township.id)">{{ township.name }}</option></select><p v-if="fieldErrors.township_id" class="field-error">{{ $t(fieldErrors.township_id[0]) }}</p></label>
                    <fieldset class="sm:col-span-2"><legend class="form-label">{{ $t('Employment type') }}</legend><div class="grid grid-cols-2 gap-2 sm:grid-cols-5"><label v-for="option in [{ value: 'full_time', label: 'Full time' }, { value: 'part_time', label: 'Part time' }, { value: 'contract', label: 'Contract' }, { value: 'temporary', label: 'Temporary' }, { value: 'internship', label: 'Internship' }]" :key="option.value" class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2.5 text-sm" :class="form.employment_types.includes(option.value) ? 'border-blue-200 bg-blue-50 text-blue-900' : 'border-slate-200 text-slate-700'"><input v-model="form.employment_types" type="checkbox" :value="option.value" class="h-4 w-4 accent-blue-700"><span>{{ $t(option.label) }}</span></label></div></fieldset>
                    <fieldset><legend class="form-label">{{ $t('Experience level') }} <span class="font-normal text-slate-500">{{ $t('(optional)') }}</span></legend><div class="grid grid-cols-2 gap-2"><label v-for="option in [{ value: 'entry', label: 'Entry level' }, { value: 'junior', label: 'Junior' }, { value: 'mid', label: 'Mid' }, { value: 'senior', label: 'Senior' }, { value: 'lead', label: 'Lead' }, { value: 'executive', label: 'Executive' }]" :key="option.value" class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2.5 text-sm" :class="form.experience_levels.includes(option.value) ? 'border-blue-200 bg-blue-50 text-blue-900' : 'border-slate-200 text-slate-700'"><input v-model="form.experience_levels" type="checkbox" :value="option.value" class="h-4 w-4 accent-blue-700"><span>{{ $t(option.label) }}</span></label></div></fieldset>
                    <fieldset><legend class="form-label">{{ $t('Work mode') }}</legend><div class="grid grid-cols-3 gap-2"><label v-for="option in [{ value: 'on_site', label: 'On site' }, { value: 'hybrid', label: 'Hybrid' }, { value: 'remote', label: 'Remote' }]" :key="option.value" class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2.5 text-sm" :class="form.work_modes.includes(option.value) ? 'border-blue-200 bg-blue-50 text-blue-900' : 'border-slate-200 text-slate-700'"><input v-model="form.work_modes" type="checkbox" :value="option.value" class="h-4 w-4 accent-blue-700"><span>{{ $t(option.label) }}</span></label></div></fieldset>
                    <label><span class="form-label">{{ $t('Job expiry date') }} <span class="font-normal text-slate-500">{{ $t('(optional)') }}</span></span><input v-model="form.application_deadline" type="date" :min="new Date(Date.now() + 86400000).toISOString().slice(0, 10)" class="form-field"><span class="mt-1 block text-xs leading-5 text-slate-500">{{ $t('Applications close at the end of this date. Leave blank for an open-ended listing.') }}</span></label>
                    <fieldset class="sm:col-span-2"><legend class="form-label">{{ $t('Monthly salary range') }} <span class="font-normal text-slate-500">{{ $t('(MMK, optional)') }}</span></legend><div class="grid gap-3 sm:grid-cols-2"><label><span class="sr-only">{{ $t('Minimum salary') }}</span><input v-model="form.salary_min" type="number" min="0" step="1000" :placeholder="$t('Minimum')" class="form-field" @input="delete fieldErrors.salary_min"></label><label><span class="sr-only">{{ $t('Maximum salary') }}</span><input v-model="form.salary_max" type="number" min="0" step="1000" :placeholder="$t('Maximum')" class="form-field" :class="{ 'field-invalid': fieldErrors.salary_max }" :aria-invalid="Boolean(fieldErrors.salary_max)" @input="delete fieldErrors.salary_max"></label></div><p v-if="fieldErrors.salary_max" class="field-error">{{ $t(fieldErrors.salary_max[0]) }}</p></fieldset>
                    <label class="sm:col-span-2"><span class="form-label">{{ $t('Job description') }}</span><textarea v-model="form.description" required maxlength="20000" rows="7" :placeholder="$t('Describe the role, responsibilities, and what success looks like.')" class="form-field" :class="{ 'field-invalid': fieldErrors.description }" :aria-invalid="Boolean(fieldErrors.description)" @input="delete fieldErrors.description"></textarea><p v-if="fieldErrors.description" class="field-error">{{ $t(fieldErrors.description[0]) }}</p><span class="mt-1 block text-right text-xs text-slate-500">{{ form.description.length }}/20,000</span></label>
                    <label class="sm:col-span-2"><span class="form-label">{{ $t('Requirements') }} <span class="font-normal text-slate-500">{{ $t('(optional)') }}</span></span><textarea v-model="form.requirements" maxlength="20000" rows="5" :placeholder="$t('List qualifications, skills, and experience. One requirement per line works well.')" class="form-field"></textarea><span class="mt-1 block text-right text-xs text-slate-500">{{ form.requirements.length }}/20,000</span></label>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-5"><p class="max-w-md text-xs leading-5 text-slate-500">{{ $t('By publishing, you confirm that this listing is accurate and complies with applicable employment laws.') }}</p><div class="flex gap-3"><a href="/#dashboard" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">{{ $t('Cancel') }}</a><button type="submit" :disabled="saving" class="inline-flex items-center gap-2 rounded-lg bg-[var(--brand-primary)] px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-[var(--brand-primary-hover)] disabled:cursor-wait disabled:opacity-60"><i :class="saving ? 'ti ti-loader-2 animate-spin' : 'ti ti-send'" aria-hidden="true" />{{ saving ? $t('Saving…') : editingId ? $t('Save changes') : $t('Publish job') }}</button></div></div>
            </form>
        </div>
    </section>
    <ConfirmationDialog :confirmation="confirmation" :busy="saving" @confirm="resolveConfirmation(true)" @cancel="resolveConfirmation(false)" />
</template>

<style scoped>
@reference "../../css/app.css";
.form-label { @apply mb-1.5 block text-sm font-semibold text-slate-700; }
.form-field { @apply mt-1 w-full rounded-lg border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-900 outline-none placeholder:text-slate-400 focus:border-blue-500 focus:ring-4 focus:ring-blue-100; }
</style>
