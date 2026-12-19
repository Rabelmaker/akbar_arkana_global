import { createRouter, createWebHistory } from 'vue-router';
import AddonGroups from './AddonGroups.vue';
import ProductImport from './ProductImport.vue';
const ProductEditor = () => import('./ProductEditor.vue');
import ProductList from './ProductList.vue';
import ProductCategories from './ProductCategories.vue';
import StaffInvitations from './StaffInvitations.vue';
import AcceptInvitation from './AcceptInvitation.vue';
import AccountSettings from './AccountSettings.vue';
import AdminLayout from './AdminLayout.vue';
import AuthPage from './AuthPage.vue';
import PlatformHome from './PlatformHome.vue';
import OnboardingPage from './OnboardingPage.vue';
import MerchantPreview from './MerchantPreview.vue';
import OperationalMaster from './OperationalMaster.vue';
import { operationPages } from './operationPages';

const pages = ['merchant/settings'];
const CashDesk = () => import('./CashDesk.vue');
export const router = createRouter({
    history: createWebHistory(),
    scrollBehavior: (_to, _from, savedPosition) => savedPosition ?? { left: 0, top: 0 },
    routes: [
        { path: '/', redirect: '/login' },
        {path:'/marketing',component:()=>import('./MarketingHome.vue')},
        { path: '/invite', component: AcceptInvitation },
        { path: '/onboarding', component: OnboardingPage },
        {path:'/subscription',component:AdminLayout,children:[{path:'',component:()=>import('./SubscriptionCenter.vue')}]},
        { path: '/platform', component: AdminLayout, props: { platform: true }, children: [
            { path: '', redirect: '/platform/overview' },
            {path:'stores',component:()=>import('./StoreUsers.vue')},
            {path:'accounts',redirect:'/platform/stores'},
            ...['health','sessions','reconciliation'].map(section=>({path:section,component:()=>import('./PlatformOperations.vue'),props:{section}})),
            {path:'seo',redirect:'/platform/overview'},
            { path: 'security', component: () => import('./SecurityCenter.vue') },
            ...['overview','ai','trial','maintenance','announcements','audit','sandbox','payments'].map(section=>({path:section,component:()=>import('./PlatformConsole.vue'),props:{section}})),
            ...['tenants', 'plans', 'history'].map(section => ({ path: section, component: PlatformHome, props: { section } })),
            { path: 'reports', component: () => import('./PlatformReports.vue') },
            { path: 'cashflow', component: () => import('./PlatformCashflow.vue') },
            { path: 'branches', redirect:'/platform/stores' },
            { path: 'referrals', component: () => import('./PlatformReferrals.vue') },
            { path: 'branches/:branch([0-9]+)/admins', redirect:'/platform/stores' },
        ] },
        { path: '/customer-access/:token([a-f0-9]{64})', component: () => import('./CustomerPinActivation.vue') },
        { path: '/customer-order/:token([a-f0-9]{64})/:order([0-9]+)', component: () => import('./SelfOrderTracking.vue') },
        { path: '/self-order/:token([a-f0-9]{64})', component: () => import('./SelfOrderTracking.vue') },
        { path: '/pay-part/:token([a-f0-9]{64})', component: () => import('./SelfOrderTracking.vue') },
        { path: '/menu/:token([a-f0-9]{64})', component: () => import('./PublicMenu.vue') },
        { path: '/order-status/:token([a-f0-9]{64})', component: () => import('./CustomerOrderStatus.vue') },
        ...['login', 'two-factor-challenge', 'register', 'forgot-password', 'reset-password/:token'].map((path) => ({ path: '/' + path, component: AuthPage })),
        {
            path: '/',
            component: AdminLayout,
            children: [
                { path: 'customer-orders', redirect: '/orders' },
                { path: 'customer-menu', redirect: { path: '/tables', query: { tab: 'menu' } } },
                { path: 'tables', component: () => import('./TablesMenu.vue') },
                { path: 'dashboard', component: () => import('./SalesInsights.vue'), props: { mode: 'dashboard' } },
                { path: 'reports', component: () => import('./SalesInsights.vue'), props: { mode: 'reports' } },
                { path: 'discounts', component: () => import('./Promotions.vue'), props: { kind: 'discounts' } },
                { path: 'vouchers', component: () => import('./Promotions.vue'), props: { kind: 'vouchers' } },
                { path: 'pos', component: () => import('./PointOfSale.vue') },
                {path:'reservations',component:()=>import('./ReservationBoard.vue')},{path:'kitchen',component:()=>import('./KitchenBoard.vue')},{path:'assets',component:()=>import('./StoreAssets.vue')},
                { path: 'orders', component: () => import('./SalesOrders.vue') },
                { path: 'shifts', component: CashDesk, props: { mode: 'shifts' } },
                { path: 'cashflow', component: CashDesk, props: { mode: 'cashflow' } },
                ...pages.map((path) => ({ path, component: MerchantPreview, props: { page: path } })),
                ...operationPages.filter(page => page.path !== 'tables').map(({ path, title }) => ({ path, component: path === 'recipes' ? () => import('./RecipeBooks.vue') : OperationalMaster, props: path === 'recipes' ? false : { resource: path, title } })),
                { path: 'products', component: ProductList },
                { path: 'products/import', component: ProductImport },
                { path: 'products/new', component: ProductEditor },
                { path: 'products/:product([0-9]+)/edit', component: ProductEditor },
                { path: 'add-ons', component: AddonGroups },
                { path: 'categories', component: ProductCategories },
                { path: 'subcategories', component: ProductCategories, props: { children: true } },
                { path: 'merchants', redirect: '/merchant/settings' },
                { path: 'staff', component: StaffInvitations, props: false },
                { path: 'roles', redirect: {path:'/staff',query:{tab:'roles'}} },
                { path: 'settings/appearance', redirect: '/settings/profile' },
                { path: 'settings/:tab(profile|security)', component: AccountSettings },
            ],
        },
    ],
});












// A tab left open across a Vite deployment may reference a removed lazy chunk.
router.onError((error, to) => {
    if (!/Failed to fetch dynamically imported module|Importing a module script failed|Loading chunk|Unable to preload CSS/i.test(String(error))) return;
    const key = 'kasiraja:chunk-recovery';
    const previous = Number(sessionStorage.getItem(key) || 0);
    if (Date.now() - previous < 60000) return;
    sessionStorage.setItem(key, String(Date.now()));
    window.location.assign(to.fullPath);
});
