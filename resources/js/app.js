import './bootstrap';
import { computed, createApp, defineAsyncComponent, h, ref, watch } from 'vue';
import Home from './pages/home.vue';
import JobSearch from './pages/jobSearch.vue';
import PostJob from './pages/postJob.vue';
import CandidatePipeline from './pages/candidatePipeline.vue';
import JobSeekerProfile from './pages/jobSeekerProfile.vue';
import SavedJobs from './pages/SavedJobs.vue';
import EmployerDashboard from './pages/employerDashboard.vue';
import InsightPage from './pages/insightPage.vue';
import MessagePage from './pages/messagePage.vue';
import LoginPage from './pages/login.vue';
import RegisterPage from './pages/register.vue';
import ForgotPasswordPage from './pages/forgotPassword.vue';
import ResetPasswordPage from './pages/resetPassword.vue';
import BillingCenter from './pages/BillingCenter.vue';
import AdminBilling from './pages/AdminBilling.vue';
import TalentSearch from './pages/TalentSearch.vue';
import TalentProfile from './pages/TalentProfile.vue';
import AdminDashboard from './pages/AdminDashboard.vue';
import CompanyDirectory from './pages/CompanyDirectory.vue';
import CompanyProfile from './pages/CompanyProfile.vue';
import AdminAdvertising from './pages/AdminAdvertising.vue';
import AuthPromptModal from './components/AuthPromptModal.vue';
import ToastViewport from './components/ToastViewport.vue';
import SiteHeader from './components/SiteHeader.vue';
import SiteFooter from './components/SiteFooter.vue';
import { t } from './i18n.js';
import { authPromptState, requestAuthentication } from './authPrompt.js';

const JobDetails = defineAsyncComponent(() => import('./pages/jobDetails.vue'));

const pages = {
    '#details': JobDetails,
    '#search': JobSearch,
    '#post-job': PostJob,
    '#pipeline': CandidatePipeline,
    '#dashboard': EmployerDashboard,
    '#insights': InsightPage,
    '#messages': MessagePage,
    '#billing': BillingCenter,
    '#admin-billing': AdminBilling,
    '#admin-ads': AdminAdvertising,
    '#admin': AdminDashboard,
    '#talent': TalentSearch,
};

const currentHash = ref(window.location.hash);
const currentRouteHash = computed(() => currentHash.value.split('?')[0]);
const authBootstrap = window.__AUTH_BOOTSTRAP__ ?? {};
const showSiteChrome = !['login', 'register', 'forgot-password', 'reset-password'].includes(authBootstrap.authPage);
window.axios.defaults.headers.common['X-CSRF-TOKEN'] = authBootstrap.csrfToken ?? '';
window.addEventListener('hashchange', () => {
    currentHash.value = window.location.hash;
});

const app = createApp({
    setup() {
        const currentPage = computed(() => {
            if (authBootstrap.authPage === 'login') return LoginPage;
            if (authBootstrap.authPage === 'register') return RegisterPage;
            if (authBootstrap.authPage === 'forgot-password') return ForgotPasswordPage;
            if (authBootstrap.authPage === 'reset-password') return ResetPasswordPage;
            if (authBootstrap.page === 'profile') return JobSeekerProfile;
            if (authBootstrap.page === 'saved-jobs') return SavedJobs;
            if (authBootstrap.page === 'companies') return CompanyDirectory;
            if (authBootstrap.page === 'company-profile') return CompanyProfile;
            if (authBootstrap.page === 'talent-profile') return TalentProfile;
            if (authBootstrap.page === 'talent-profile-preview') return TalentProfile;
            if (authBootstrap.page === 'admin' && !currentHash.value) return AdminDashboard;
            if (authBootstrap.page === 'search' && !currentHash.value) return JobSearch;
            const employerPages = ['#post-job', '#pipeline', '#dashboard', '#billing', '#talent'];
            const adminPages = ['#admin', '#admin-billing', '#admin-ads'];
            if (employerPages.includes(currentRouteHash.value) && authBootstrap.role !== 'employer') return Home;
            if (adminPages.includes(currentRouteHash.value) && authBootstrap.role !== 'admin') return Home;
            if (currentRouteHash.value === '#messages' && !authBootstrap.authenticated) return Home;
            return pages[currentRouteHash.value] ?? Home;
        });

        const guestOnlyContexts = {
            '#post-job': 'postJob',
            '#pipeline': 'applications',
            '#dashboard': 'dashboard',
            '#billing': 'billing',
            '#talent': 'talent',
            '#messages': 'messages',
            '#admin': 'admin',
            '#admin-billing': 'admin',
            '#admin-ads': 'admin',
        };
        watch(currentRouteHash, (route) => {
            if (!authBootstrap.authenticated && guestOnlyContexts[route]) requestAuthentication(guestOnlyContexts[route]);
        }, { immediate: true });

        const sharedHeader = showSiteChrome ? h(SiteHeader, {
            isAuthenticated: authBootstrap.authenticated,
            csrfToken: authBootstrap.csrfToken,
            userRole: authBootstrap.role,
            userName: authBootstrap.userName,
            userEmail: authBootstrap.userEmail,
            profilePhotoUrl: authBootstrap.profilePhotoUrl,
        }) : null;
        const sharedFooter = showSiteChrome
            ? h(SiteFooter, { isAuthenticated: authBootstrap.authenticated, userRole: authBootstrap.role })
            : null;

        return () => h('div', { class: 'min-h-screen bg-slate-50 text-slate-900' }, [
            sharedHeader,
            h('main', { id: 'page-content' }, [h(currentPage.value)]),
            sharedFooter,
            h(AuthPromptModal, {
                open: authPromptState.open,
                context: authPromptState.context,
            }),
            h(ToastViewport),
        ]);
    },
});
app.config.globalProperties.$t = t;
app.mount('#app');
