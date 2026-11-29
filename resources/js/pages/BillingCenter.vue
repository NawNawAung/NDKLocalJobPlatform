<script setup>
import { computed, onMounted, ref } from 'vue';
import { apiErrorMessage, apiFieldErrors } from '../formErrors.js';
import ConfirmationDialog from '../components/ConfirmationDialog.vue';
import { useConfirmation } from '../useConfirmation.js';

const data = ref(null);
const loading = ref(true);
const submitting = ref(false);
const error = ref('');
const notice = ref('');
const packageJobs = ref({});
const coupon = ref('');
const activeOrder = ref(null);
const referenceNumber = ref('');
const proof = ref(null);
const fieldErrors = ref({});
const planConfirmation = ref(null);
const { confirmation, askConfirmation, resolveConfirmation } = useConfirmation();
const selectedPlan = computed(() => data.value?.plans?.find((plan) => plan.slug === data.value?.plan?.slug));
const jobPromotionProducts = computed(() => data.value?.products?.filter((product) => product.product_type === 'job_promotion') ?? []);
const companyPromotionProducts = computed(() => data.value?.products?.filter((product) => product.product_type === 'company_promotion') ?? []);

function money(amount, currency = 'MMK') {
    return `${new Intl.NumberFormat('en-US').format(amount ?? 0)} ${currency}`;
}
function orderStatusLabel(status) {
    return (status ?? 'unknown').replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}
function orderStatusClass(status) {
    if (status === 'paid' || status === 'completed') return 'bg-emerald-50 text-emerald-800 ring-emerald-600/20';
    if (status === 'cancelled' || status === 'payment_failed') return 'bg-red-50 text-red-800 ring-red-600/20';
    return 'bg-amber-50 text-amber-900 ring-amber-600/20';
}
function featureRows(plan) {
    const values = plan?.features ?? {};
    const activeJobs = values.max_active_jobs < 0 ? 'Unlimited active jobs' : `${values.max_active_jobs ?? 1} active job${values.max_active_jobs === 1 ? '' : 's'}`;
    const cv = values.candidate_cv_downloads < 0 ? 'Unlimited application CV downloads' : `${values.candidate_cv_downloads ?? 0} application CV downloads per month`;
    return [activeJobs, cv, `${values.analytics_level ?? 'basic'} analytics`];
}
async function load() {
    loading.value = true;
    error.value = '';
    try {
        const { data: result } = await window.axios.get('/api/employer/billing');
        data.value = result;
    } catch (exception) {
        error.value = exception.response?.data?.message ?? 'Could not load billing information.';
    } finally { loading.value = false; }
}
async function startPlan(plan) {
    if (plan.price_amount === 0 || plan.billing_interval === 'custom') return;
    planConfirmation.value = plan;
}
async function confirmPlanOrder() {
    const plan = planConfirmation.value;
    if (!plan || submitting.value) return;
    submitting.value = true; error.value = ''; notice.value = '';
    try {
        const { data: result } = await window.axios.post('/api/employer/billing/orders', { plan_slug: plan.slug, promotion_code: coupon.value || undefined });
        planConfirmation.value = null;
        activeOrder.value = result.order;
        notice.value = result.message;
        await load();
    } catch (exception) { error.value = exception.response?.data?.message ?? 'Could not create this order.'; }
    finally { submitting.value = false; }
}
async function buyPromotion(product) {
    if (!await askConfirmation({
        title: `Order ${product.name}?`,
        message: 'This will create an unpaid order. No payment is taken until you submit a transfer receipt and it is reviewed.',
        details: [`${product.slots} featured job slots`, `${product.duration_days} featured day(s) per job`, `Package valid for ${product.package_validity_days} days`, `Price: ${money(product.price_amount, product.currency)}`],
        confirmLabel: 'Create unpaid order',
    })) return;
    submitting.value = true; error.value = ''; notice.value = '';
    try {
        const { data: result } = await window.axios.post('/api/employer/billing/orders', { product_slug: product.slug, promotion_code: coupon.value || undefined });
        activeOrder.value = result.order;
        notice.value = result.message;
        await load();
    } catch (exception) { error.value = exception.response?.data?.message ?? 'Could not create this order.'; }
    finally { submitting.value = false; }
}
async function assignFeaturedJob(featuredPackage) {
    const jobId = Number(packageJobs.value[featuredPackage.id]);
    if (!jobId) { error.value = 'Choose one of your published jobs.'; return; }
    const job = data.value?.jobs?.find((item) => item.id === jobId);
    if (!await askConfirmation({
        title: 'Feature this job?',
        message: `Use one of your available featured slots for “${job?.title ?? 'this job'}”. The promotion will run for ${featuredPackage.promotion_duration_days} day(s) and cannot be reassigned.`,
        confirmLabel: 'Use featured slot',
    })) return;
    submitting.value = true; error.value = ''; notice.value = '';
    try {
        const { data: result } = await window.axios.post(`/api/employer/billing/featured-packages/${featuredPackage.id}/assign`, { job_id: jobId });
        notice.value = result.message;
        await load();
    } catch (exception) { error.value = exception.response?.data?.message ?? 'Could not assign this featured placement.'; }
    finally { submitting.value = false; }
}
async function buyCompanyPromotion(product) {
    if (!await askConfirmation({
        title: `Order ${product.name}?`,
        message: 'This will create an unpaid sponsored-placement order. No payment is taken until you submit a transfer receipt and it is reviewed.',
        details: [`Sponsored company placement for ${product.duration_days} days`, `Price: ${money(product.price_amount, product.currency)}`],
        confirmLabel: 'Create unpaid order',
    })) return;
    submitting.value = true; error.value = ''; notice.value = '';
    try {
        const { data: result } = await window.axios.post('/api/employer/billing/orders', { product_slug: product.slug, promotion_code: coupon.value || undefined });
        activeOrder.value = result.order;
        notice.value = result.message;
        await load();
    } catch (exception) { error.value = exception.response?.data?.message ?? 'Could not create this order.'; }
    finally { submitting.value = false; }
}
function chooseOrder(order) {
    if (['pending_payment', 'payment_failed'].includes(order.status)) {
        activeOrder.value = { id: order.id, order_number: order.order_number, total_amount: order.total_amount, currency: order.currency };
        proof.value = null; referenceNumber.value = '';
    }
}
async function submitProof() {
    fieldErrors.value = {};
    if (!activeOrder.value) {
        error.value = 'Please choose an unpaid order first.';
        return;
    }
    if (!proof.value) {
        fieldErrors.value.proof = ['Please attach a payment receipt.'];
        error.value = 'Please review the highlighted fields.';
        return;
    }
    submitting.value = true; error.value = ''; notice.value = '';
    const form = new FormData();
    form.append('payment_method', 'bank_transfer');
    if (referenceNumber.value.trim()) form.append('reference_number', referenceNumber.value.trim());
    form.append('proof', proof.value);
    try {
        const { data: result } = await window.axios.post(`/api/employer/billing/orders/${activeOrder.value.id}/payments`, form);
        notice.value = result.message;
        activeOrder.value = null; proof.value = null; referenceNumber.value = '';
        await load();
    } catch (exception) {
        fieldErrors.value = apiFieldErrors(exception);
        error.value = apiErrorMessage(exception, 'Unable to submit the payment receipt. Please try again.');
    }
    finally { submitting.value = false; }
}
async function cancelOrder(order) {
    if (!await askConfirmation({
        title: 'Cancel this unpaid order?',
        message: `Order ${order.order_number} will be cancelled and cannot be paid or reactivated. You can create a new order later.`,
        confirmLabel: 'Cancel order',
        danger: true,
    })) return;
    submitting.value = true; error.value = ''; notice.value = '';
    try {
        const { data: result } = await window.axios.patch(`/api/employer/billing/orders/${order.id}/cancel`);
        notice.value = result.message;
        if (activeOrder.value?.id === order.id) activeOrder.value = null;
        await load();
    } catch (exception) { error.value = exception.response?.data?.message ?? 'Could not cancel this order.'; }
    finally { submitting.value = false; }
}
onMounted(load);
</script>

<template>
    <section class="min-h-[70vh] bg-slate-50 px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-6xl">
            <div class="mb-7"><p class="text-sm font-semibold text-[var(--brand-primary)]">Employer account</p><h1 class="mt-1 text-3xl font-bold tracking-tight text-[var(--brand-ink)]">Plans &amp; billing</h1><p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">Choose an employer plan or purchase visibility for a published job. Job seekers continue to search and apply for free.</p></div>
            <p v-if="error" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $t(error) }}</p>
            <div v-if="loading" class="rounded-xl border border-slate-200 bg-white p-10 text-center text-sm text-slate-500">Loading plans and orders…</div>
            <template v-else-if="data">
                <section class="mb-6 grid gap-4 lg:grid-cols-[1.2fr_0.8fr]">
                    <article class="rounded-xl border border-blue-100 bg-white p-5 shadow-sm"><div class="flex flex-wrap items-start justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-wide text-blue-700">Current plan</p><h2 class="mt-1 text-xl font-bold text-slate-950">{{ data.plan?.name || 'Free' }}</h2><p class="mt-1 text-sm text-slate-600">{{ data.plan?.description }}</p></div><span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold capitalize text-blue-800">{{ data.plan?.subscription_ends_at ? `Paid through ${new Date(data.plan.subscription_ends_at).toLocaleDateString()}` : 'Active' }}</span></div><div class="mt-5 grid gap-4 sm:grid-cols-2"><div><div class="flex justify-between text-xs text-slate-600"><span>Active jobs</span><span>{{ data.usage.active_jobs }} / {{ data.usage.active_jobs_limit < 0 ? '∞' : data.usage.active_jobs_limit }}</span></div><div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-blue-700" :style="{ width: `${data.usage.active_jobs_limit < 0 ? 0 : Math.min(100, data.usage.active_jobs / Math.max(1, data.usage.active_jobs_limit) * 100)}%` }" /></div></div><div><div class="flex justify-between text-xs text-slate-600"><span>Application CV downloads this month</span><span>{{ data.usage.application_cv_downloads }} / {{ data.usage.application_cv_downloads_limit < 0 ? '∞' : data.usage.application_cv_downloads_limit }}</span></div><div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-indigo-600" :style="{ width: `${data.usage.application_cv_downloads_limit < 0 ? 0 : Math.min(100, data.usage.application_cv_downloads / Math.max(1, data.usage.application_cv_downloads_limit) * 100)}%` }" /></div></div></div></article>
                    <article class="rounded-xl border border-amber-200 bg-amber-50 p-5">
                        <h2 class="font-bold text-amber-950">Manual bank transfer</h2>
                        <p v-if="data.transfer_instructions.configured" class="mt-2 text-sm leading-6 text-amber-950">{{ data.transfer_instructions.bank_name }}<br>{{ data.transfer_instructions.account_name }}<br>{{ data.transfer_instructions.account_number }}<br>{{ data.transfer_instructions.payment_note }}</p>
                        <p v-else class="mt-2 text-sm leading-6 text-amber-950">Bank transfer details are not available for this demo. Please do not send money. Contact the platform administrator for payment instructions.</p>
                        <p v-if="data.transfer_instructions.configured" class="mt-3 text-xs leading-5 text-amber-900">Payment is checked manually. Upload a receipt and wait for an administrator to confirm it before your order is activated.</p>
                    </article>
                </section>

                <section class="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6"><div class="flex flex-wrap items-end justify-between gap-4"><div><h2 class="text-lg font-bold text-slate-950">Employer plans</h2><p class="mt-1 text-sm text-slate-600">Features are enforced by server-side entitlements.</p></div><label class="w-full max-w-xs text-xs font-semibold text-slate-600">Promotion code (optional)<input v-model="coupon" type="text" maxlength="40" placeholder="Enter a code" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal text-slate-900 outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-100 px-3.5 py-3"></label></div>
                    <div class="mt-5 grid gap-4 md:grid-cols-3"><article v-for="plan in data.plans" :key="plan.id" class="flex flex-col rounded-xl border p-5" :class="plan.slug === data.plan?.slug ? 'border-blue-300 bg-blue-50/50 ring-1 ring-blue-200' : 'border-slate-200'"><div><div class="flex items-center justify-between gap-2"><h3 class="font-bold text-slate-950">{{ plan.name }}</h3><span v-if="plan.slug === data.plan?.slug" class="rounded-full bg-blue-100 px-2.5 py-1 text-[11px] font-bold text-blue-900">Current</span></div><p class="mt-2 text-2xl font-extrabold text-[var(--brand-ink)]">{{ plan.billing_interval === 'custom' ? 'Custom' : money(plan.price_amount, plan.currency) }}<span v-if="plan.billing_interval !== 'custom' && plan.price_amount" class="text-xs font-medium text-slate-500"> / month</span></p><p class="mt-2 min-h-10 text-sm leading-5 text-slate-600">{{ plan.description }}</p><ul class="mt-4 space-y-2 text-sm text-slate-700"><li v-for="feature in featureRows(plan)" :key="feature" class="flex gap-2"><i class="ti ti-check mt-0.5 text-blue-700" aria-hidden="true"/><span>{{ feature }}</span></li></ul></div><div v-if="plan.billing_interval === 'custom'" class="mt-5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-center text-sm text-slate-600">Contact the platform team for a custom quote.</div><button v-else-if="plan.price_amount > 0 && (plan.slug !== data.plan?.slug || data.plan?.subscription_ends_at)" type="button" :disabled="submitting" class="mt-5 rounded-lg bg-[var(--brand-primary)] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[var(--brand-primary-hover)] disabled:opacity-50" @click="startPlan(plan)">{{ submitting ? 'Preparing…' : plan.slug === data.plan?.slug ? 'Extend plan' : 'Choose ' + plan.name }}</button><span v-else class="mt-5 rounded-lg border border-slate-200 px-4 py-2.5 text-center text-sm font-semibold text-slate-500">{{ plan.slug === data.plan?.slug ? 'Current plan' : 'Included' }}</span></article></div>
                </section>

                <section v-if="jobPromotionProducts.length" class="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6"><h2 class="text-lg font-bold text-slate-950">Featured job packages</h2><p class="mt-1 text-sm text-slate-600">Buy a package, then use its featured slots on your published jobs. Featured jobs are clearly labelled and end automatically.</p><div class="mt-4 grid gap-4 md:grid-cols-3"><article v-for="product in jobPromotionProducts" :key="product.slug" class="rounded-lg border border-slate-200 p-4"><p class="font-semibold text-slate-900">{{ product.name }}</p><p class="mt-1 text-sm leading-5 text-slate-600">{{ product.description }}</p><p class="mt-2 text-xs text-slate-600">{{ product.slots }} slot(s) · {{ product.duration_days }} featured day(s) per job · package valid {{ product.package_validity_days }} days</p><p class="mt-3 text-sm font-bold text-blue-900">{{ money(product.price_amount, product.currency) }}</p><button type="button" :disabled="submitting" class="mt-3 w-full rounded-md bg-blue-800 px-3 py-2.5 text-sm font-semibold text-white disabled:opacity-40" @click="buyPromotion(product)">Order package</button></article></div></section>

                <section v-if="data.featured_packages?.length" class="mb-6 rounded-xl border border-blue-100 bg-blue-50/40 p-5 shadow-sm sm:p-6"><h2 class="text-lg font-bold text-slate-950">Your featured-job packages</h2><div class="mt-4 space-y-4"><article v-for="featuredPackage in data.featured_packages" :key="featuredPackage.id" class="rounded-xl border border-slate-200 bg-white p-4"><div class="flex flex-wrap items-start justify-between gap-3"><div><h3 class="font-semibold text-slate-900">{{ featuredPackage.slots_remaining }} of {{ featuredPackage.slots_total }} slots remaining</h3><p class="mt-1 text-xs text-slate-600">{{ featuredPackage.promotion_duration_days }} featured day(s) per job · expires {{ new Date(featuredPackage.expires_at).toLocaleDateString() }}</p></div><span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="featuredPackage.expired ? 'bg-slate-100 text-slate-600' : 'bg-emerald-50 text-emerald-800'">{{ featuredPackage.expired ? 'Expired' : 'Available' }}</span></div><div v-if="featuredPackage.slots_remaining && !featuredPackage.expired" class="mt-4 flex flex-col gap-2 sm:flex-row"><select v-model="packageJobs[featuredPackage.id]" class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 px-3.5 focus:border-blue-500 focus:ring-4 focus:ring-blue-100"><option value="">Choose a published job</option><option v-for="job in data.jobs" :key="job.id" :value="String(job.id)">{{ job.title }}</option></select><button type="button" :disabled="submitting || !packageJobs[featuredPackage.id]" class="rounded-lg bg-[var(--brand-primary)] px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50" @click="assignFeaturedJob(featuredPackage)">Feature selected job</button></div><ul v-if="featuredPackage.promotions?.length" class="mt-3 divide-y divide-slate-100 text-xs text-slate-600"><li v-for="(promotion, index) in featuredPackage.promotions" :key="index" class="py-2">{{ promotion.job_title || 'Job listing' }} · {{ promotion.status }} · ends {{ promotion.ends_at ? new Date(promotion.ends_at).toLocaleDateString() : '—' }}</li></ul></article></div></section>

                <section v-if="companyPromotionProducts.length" class="mb-6 rounded-xl border border-blue-100 bg-blue-50/50 p-5 shadow-sm sm:p-6"><div class="flex flex-wrap items-start justify-between gap-3"><div><span class="inline-flex items-center gap-1 rounded-full bg-blue-100 px-2.5 py-1 text-xs font-bold uppercase text-blue-900"><i class="ti ti-ad" aria-hidden="true"/>Sponsored placement</span><h2 class="mt-2 text-lg font-bold text-slate-950">Featured company spotlight</h2><p class="mt-1 max-w-2xl text-sm text-slate-600">Promote the company profile in the home page spotlight. The card is visibly marked Sponsored and stops after its display limit or end date.</p></div></div><div class="mt-4 grid gap-4 sm:grid-cols-2"> <article v-for="product in companyPromotionProducts" :key="product.slug" class="rounded-xl border border-slate-200 bg-white p-4"><h3 class="font-semibold text-slate-900">{{ product.name }}</h3><p class="mt-1 text-sm text-slate-600">{{ product.description }}</p><p class="mt-3 text-lg font-bold text-blue-900">{{ money(product.price_amount, product.currency) }} <span class="text-xs font-medium text-slate-500">· {{ product.duration_days }} days</span></p><button type="button" :disabled="submitting" class="mt-3 w-full rounded-lg bg-[var(--brand-primary)] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[var(--brand-primary-hover)] disabled:opacity-50" @click="buyCompanyPromotion(product)">{{ submitting ? 'Preparing…' : 'Order sponsored company placement' }}</button></article></div></section>

                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <header class="border-b border-slate-100 px-5 py-5 sm:px-6">
                        <h2 class="text-lg font-bold text-slate-950">Orders, payments &amp; invoices</h2>
                        <p class="mt-1 text-sm text-slate-600">Receipts are reviewed manually before a plan or promotion is activated.</p>
                    </header>
                    <div v-if="data.orders.length" class="space-y-3 bg-slate-50/60 p-4 sm:p-5">
                        <article v-for="order in data.orders" :key="order.id" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                            <div class="grid gap-4 p-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start sm:p-5">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Order</span>
                                        <span class="break-all font-semibold text-slate-900">{{ order.order_number }}</span>
                                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset" :class="orderStatusClass(order.status)">
                                            <span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true" />{{ orderStatusLabel(order.status) }}
                                        </span>
                                    </div>
                                    <p class="mt-2 text-base font-semibold leading-6 text-slate-900">{{ order.items.map(item => item.name).join(', ') }}</p>
                                    <p class="mt-1 text-xs text-slate-500">Placed {{ order.created_at ? new Date(order.created_at).toLocaleDateString() : '—' }}<span v-if="order.latest_payment_status"> · Latest payment: {{ orderStatusLabel(order.latest_payment_status) }}</span></p>
                                </div>
                                <div class="sm:min-w-40 sm:text-right">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Order total</p>
                                    <p class="mt-1 text-xl font-bold tracking-tight text-[var(--brand-ink)]">{{ money(order.total_amount, order.currency) }}</p>
                                </div>
                            </div>
                            <div class="flex flex-col gap-2 border-t border-slate-100 bg-slate-50/70 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                                <details v-if="order.payments?.length" class="order-2 text-sm sm:order-1">
                                    <summary class="w-fit cursor-pointer font-semibold text-blue-800 hover:text-blue-900">Payment history ({{ order.payments.length }})</summary>
                                    <div class="mt-3 space-y-2 sm:max-w-2xl">
                                        <div v-for="payment in order.payments" :key="payment.id" class="rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-xs text-slate-600">
                                            <p class="font-semibold text-slate-800">{{ orderStatusLabel(payment.status) }}<span v-if="payment.reference"> · Ref {{ payment.reference }}</span></p>
                                            <p v-if="payment.submitted_at" class="mt-1">Submitted {{ new Date(payment.submitted_at).toLocaleString() }}</p>
                                            <p v-if="payment.failure_reason" class="mt-1 text-red-700">{{ payment.failure_reason }}</p>
                                            <p v-for="(refund, index) in payment.refunds" :key="index" class="mt-1 text-amber-800">Refund {{ money(refund.amount, refund.currency) }} · {{ refund.reason }}<span v-if="refund.reference_number"> · Ref {{ refund.reference_number }}</span></p>
                                        </div>
                                    </div>
                                </details>
                                <div class="order-1 flex flex-col gap-2 sm:order-2 sm:flex-row sm:justify-end">
                                    <button v-if="['pending_payment', 'payment_failed'].includes(order.status)" type="button" class="inline-flex items-center justify-center gap-2 rounded-lg bg-[var(--brand-primary)] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[var(--brand-primary-hover)]" @click="chooseOrder(order)"><i class="ti ti-upload" aria-hidden="true" />Submit transfer receipt</button>
                                    <button v-if="['pending_payment', 'payment_failed'].includes(order.status)" type="button" :disabled="submitting" class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-100 disabled:opacity-50" @click="cancelOrder(order)">Cancel order</button>
                                    <a v-if="order.invoice_id" :href="`/api/billing/invoices/${order.invoice_id}`" target="_blank" rel="noopener" class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-100"><i class="ti ti-file-invoice" aria-hidden="true" />View invoice</a>
                                </div>
                            </div>
                        </article>
                    </div>
                    <div v-else class="px-5 py-12 text-center">
                        <span class="mx-auto grid h-11 w-11 place-items-center rounded-full bg-slate-100 text-slate-500"><i class="ti ti-receipt text-xl" aria-hidden="true" /></span>
                        <p class="mt-3 font-semibold text-slate-800">No orders yet</p>
                        <p class="mt-1 text-sm text-slate-500">Your plan and promotion orders will appear here.</p>
                    </div>
                    <ConfirmationDialog :confirmation="confirmation" :busy="submitting" @confirm="resolveConfirmation(true)" @cancel="resolveConfirmation(false)" />
                </section>

                <section v-if="activeOrder" class="mt-6 rounded-xl border border-blue-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-4"><div><h2 class="font-bold text-slate-950">Submit transfer receipt</h2><p class="mt-1 text-sm text-slate-600">Order {{ activeOrder.order_number }} · {{ money(activeOrder.total_amount, activeOrder.currency) }}</p></div><button type="button" class="text-sm font-semibold text-slate-500 hover:text-slate-900" @click="activeOrder = null">Close</button></div>
                    <form novalidate class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="submitProof">
                        <label class="text-xs font-semibold text-slate-600">Bank transfer reference (optional)<input v-model="referenceNumber" type="text" maxlength="120" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-normal text-slate-900 px-3.5 focus:border-blue-500 focus:ring-4 focus:ring-blue-100"></label>
                        <label class="text-xs font-semibold text-slate-600">Receipt image or PDF<input required type="file" accept="image/jpeg,image/png,application/pdf" class="mt-1 block w-full rounded-lg border border-slate-300 p-2 text-sm text-slate-700 px-3.5 focus:border-blue-500 focus:ring-4 focus:ring-blue-100" :class="{ 'field-invalid': fieldErrors.proof }" :aria-invalid="Boolean(fieldErrors.proof)" @change="proof = $event.target.files?.[0] ?? null; delete fieldErrors.proof"><span v-if="fieldErrors.proof" class="field-error">{{ fieldErrors.proof[0] }}</span></label>
                        <div class="sm:col-span-2"><button :disabled="submitting" class="rounded-lg bg-[var(--brand-primary)] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-50">{{ submitting ? 'Submitting…' : 'Submit for review' }}</button></div>
                    </form>
                </section>
                <Teleport to="body">
                    <div v-if="planConfirmation" class="fixed inset-0 z-[100] flex items-end justify-center bg-slate-950/55 p-0 backdrop-blur-[2px] sm:items-center sm:p-5" @click.self="!submitting && (planConfirmation = null)" @keydown.esc="!submitting && (planConfirmation = null)">
                        <section class="w-full max-w-lg rounded-t-2xl bg-white p-6 shadow-2xl sm:rounded-2xl sm:p-7" role="dialog" aria-modal="true" aria-labelledby="plan-confirmation-title" aria-describedby="plan-confirmation-description">
                            <div class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-blue-50 text-2xl text-blue-800"><i class="ti ti-receipt" aria-hidden="true" /></div>
                            <h2 id="plan-confirmation-title" class="mt-4 text-center text-xl font-bold text-slate-950">Confirm plan selection</h2>
                            <p id="plan-confirmation-description" class="mt-2 text-center text-sm leading-6 text-slate-600">Review the plan details before continuing. This creates an order; it does not charge you automatically.</p>
                            <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div><h3 class="font-bold text-slate-900">{{ planConfirmation.name }}</h3><p class="mt-1 text-sm text-slate-600">{{ planConfirmation.description }}</p></div>
                                    <p class="shrink-0 text-right text-lg font-bold text-[var(--brand-ink)]">{{ money(planConfirmation.price_amount, planConfirmation.currency) }}<span v-if="planConfirmation.billing_interval !== 'custom'" class="block text-xs font-medium text-slate-500">per {{ planConfirmation.billing_interval }}</span></p>
                                </div>
                                <ul class="mt-4 space-y-2 border-t border-slate-200 pt-4 text-sm text-slate-700">
                                    <li v-for="feature in featureRows(planConfirmation)" :key="feature" class="flex items-start gap-2"><i class="ti ti-check mt-0.5 text-blue-700" aria-hidden="true" /><span>{{ feature }}</span></li>
                                </ul>
                                <p v-if="coupon.trim()" class="mt-4 border-t border-slate-200 pt-3 text-sm text-slate-600">Promotion code <strong class="text-slate-900">{{ coupon.trim() }}</strong> will be checked and applied if valid.</p>
                            </div>
                            <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-3 text-sm leading-5 text-amber-950">You’ll receive an unpaid order next. Follow the billing instructions and submit a transfer receipt; the plan activates after manual review.</p>
                            <div v-if="error" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3.5 py-3 text-sm text-red-800" role="alert">{{ $t(error) }}</div>
                            <footer class="mt-6 flex justify-end gap-3 border-t border-slate-100 pt-5">
                                <button type="button" :disabled="submitting" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50" @click="planConfirmation = null">Cancel</button>
                                <button type="button" :disabled="submitting" class="inline-flex items-center gap-2 rounded-lg bg-[var(--brand-primary)] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[var(--brand-primary-hover)] disabled:cursor-wait disabled:opacity-60" @click="confirmPlanOrder"><i :class="submitting ? 'ti ti-loader-2 animate-spin' : 'ti ti-arrow-right'" aria-hidden="true" />{{ submitting ? 'Creating order…' : 'Confirm and continue' }}</button>
                            </footer>
                        </section>
                    </div>
                </Teleport>
            </template>
        </div>
    </section>
</template>
