<script setup lang="ts">
import SidebarLink from './SidebarLink.vue';
import { useAccount } from './account';
import ReservationNotifications from './ReservationNotifications.vue';

const OrderNotifications=asyncHelp(()=>import('./OrderNotifications.vue'));
import {defineAsyncComponent as asyncHelp} from 'vue';
const HelpCenter=asyncHelp(()=>import('./HelpCenter.vue'));
import { defineAsyncComponent, computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
const LogoMark = defineAsyncComponent(() => import('./LogoMark.vue'));
const FullscreenToggle = defineAsyncComponent(() => import('./FullscreenToggle.vue'));
import Brand from './Brand.vue';
import PlatformNotices from './PlatformNotices.vue';
const AccountMenu = defineAsyncComponent(() => import('./AccountMenu.vue'));
import BranchSwitcher from './BranchSwitcher.vue';
import ThemeToggle from './ThemeToggle.vue';
import LanguageMenu from './LanguageMenu.vue';

import { useMerchantContext } from './merchantContext';
import { usePreferences } from './preferences';
import { operationPages } from './operationPages';

const preferences = usePreferences();
const { t } = preferences;
const route = useRoute();
const props = withDefaults(defineProps<{ platform?: boolean }>(), { platform: false });
const account = useAccount();
const platform = computed(() => props.platform || (route.path.startsWith('/settings/') && !!account.user?.is_platform_admin));
onMounted(() => { if (route.path.startsWith('/settings/')) void account.load().catch(() => {}); });
const isActive = (path: string) => route.path === path || route.path.startsWith(path + '/');
const featurePaths:Record<string,string>={'/ingredients':'recipes','/recipes':'recipes','/discounts':'promotions','/vouchers':'promotions'};
const locked=(path:string)=>!!merchants.context?.entitlements?.features && !!featurePaths[path] && !merchants.context.entitlements.features.includes(featurePaths[path]);

const merchants = useMerchantContext();
const securityAlert=ref(false)
let releaseSecurity:(()=>void)|undefined
let disposed=false
onMounted(async()=>{
 if(!platform.value)return
 try{
 const {securityRealtime}=await import('./realtime')
 if(disposed)return
 releaseSecurity=await securityRealtime(()=>{securityAlert.value=true})
 if(disposed)releaseSecurity()
 }catch{ /* Dashboard counts remain available offline. */ }
})
onUnmounted(()=>{disposed=true;releaseSecurity?.()})
const collapsed = ref(false);
const menuOpen = ref(window.innerWidth >= 1280);
const mobileQuery = matchMedia('(max-width: 1279.98px)');
const mobile = ref(mobileQuery.matches);
const scrolled = ref(window.scrollY > 8);
function updateScroll() { scrolled.value = window.scrollY > 8; }

function updateViewport() {
    mobile.value = mobileQuery.matches;
    menuOpen.value = !mobile.value;
}
onMounted(() => {
    if (!platform.value) void merchants.request();
    mobileQuery.addEventListener('change', updateViewport);
    window.addEventListener('scroll', updateScroll, { passive: true });
    updateScroll();
});
onUnmounted(() => {
    mobileQuery.removeEventListener('change', updateViewport);
    window.removeEventListener('scroll', updateScroll);
});
watch(() => route.path, () => { if (mobile.value) menuOpen.value = false; });
const links = [
    ['/dashboard', 'ri-home-smile-line', 'Dasbor', 'Dashboard'],
    ['/pos', 'ri-shopping-cart-2-line', 'Kasir', 'Point of sale', 'pos.use'],
    ['/reservations','ri-calendar-check-line','Reservasi','Reservations','reservations.view'],
    ['/kitchen','ri-restaurant-2-line','Dapur','Kitchen','kitchen.view'],
    ['/assets','ri-fridge-line','Aset toko','Store assets','assets.view'],
    ['/orders', 'ri-file-list-3-line', 'Pesanan', 'Orders', 'orders.view'],
    ['/shifts', 'ri-time-line', 'Shift kasir', 'Cashier shifts', 'shifts.view'],
    ['/cashflow', 'ri-exchange-dollar-line', 'Cashflow harian', 'Daily cashflow', 'cashflow.view'],
    ['/reports', 'ri-bar-chart-box-line', 'Laporan', 'Reports', 'reports.view'],
    ['/discounts', 'ri-percent-line', 'Diskon', 'Discounts', 'discounts.view'],
    ['/vouchers', 'ri-coupon-3-line', 'Voucher', 'Vouchers', 'vouchers.view'],
    ['/products', 'ri-box-3-line', 'Produk', 'Products', 'products.view'],
    ['/add-ons', 'ri-list-settings-line', 'Add-on', 'Add-ons', 'addons.view'],
    ['/categories', 'ri-stack-line', 'Kategori', 'Categories', 'categories.view'],
    ['/subcategories', 'ri-list-indefinite', 'Subkategori', 'Subcategories', 'categories.view'],
    ...operationPages.map(({ path, icon, title, permission }) => ['/' + path, icon, title,
        ({ tables: 'Table management', ingredients: 'Ingredients', recipes: 'Recipes', packaging: 'Packaging', customers: 'Customers' } as Record<string, string>)[path], permission]),
    ['/staff', 'ri-team-line', 'Akun staf dan peran', 'Staff accounts and roles', 'staff.view'],
    ['/subscription','ri-vip-crown-line','Langganan','Subscription'],
    ['/merchant/settings', 'ri-settings-4-line', 'Pengaturan toko', 'Store settings', 'settings.view'],
];
const visibleLinks = computed(() => platform.value ? [
    ['/platform/security','ri-shield-check-line','Pusat keamanan','Security center'],
    ['/platform/stores','ri-team-line','Toko & pengguna','Stores & users'],
    ['/platform/health','ri-pulse-line','Kesehatan sistem','System health'],
    ['/platform/sessions','ri-computer-line','Sesi aktif','Active sessions'],
    ['/platform/reconciliation','ri-bank-line','Rekonsiliasi','Reconciliation'],
    ['/platform/overview','ri-dashboard-line','Ringkasan platform','Platform overview'],
    ['/platform/ai','ri-robot-2-line','Asisten AI','AI assistant'],

    ['/platform/trial','ri-gift-line','Trial gratis','Free trial'],
    ['/platform/maintenance','ri-tools-line','Maintenance','Maintenance'],
    ['/platform/announcements','ri-megaphone-line','Pengumuman','Announcements'],
    ['/platform/audit','ri-shield-check-line','Audit platform','Platform audit'],
    ['/platform/sandbox','ri-flask-line','Sandbox toko','Store sandbox'],
    ['/platform/payments','ri-bank-card-line','Pembayaran gateway','Gateway payments'],
    ['/platform/tenants', 'ri-store-2-line', 'Langganan toko', 'Store subscriptions'],

    ['/platform/plans', 'ri-vip-crown-line', 'Paket langganan', 'Subscription plans'],
    ['/platform/history', 'ri-history-line', 'Riwayat dan audit', 'History and audit'],
    ['/platform/reports', 'ri-bar-chart-box-line', 'Laporan langganan', 'Subscription reports'],
    ['/platform/cashflow', 'ri-exchange-dollar-line', 'Cashflow platform', 'Platform cashflow'],
    ['/platform/referrals', 'ri-share-forward-line', 'Referral', 'Referrals'],
] : links.filter(([, , , , permission]) => !permission || (merchants.context ? merchants.context.permissions.some((granted) => granted === permission || (permission === 'staff.view' && ['staff.create','staff.manage','roles.view','roles.manage'].includes(granted))) : permission !== 'staff.manage')));
const compact = computed(() => collapsed.value && !mobile.value);
const groups = computed(() => platform.value ? [
    {title:t('Ringkasan','Overview'),paths:['/platform/overview']},
    {title:'Merchant',paths:['/platform/stores']},
    {title:t('Langganan','Subscriptions'),paths:['/platform/tenants','/platform/plans','/platform/trial','/platform/history']},
    {title:t('Keuangan','Finance'),paths:['/platform/payments','/platform/reconciliation','/platform/reports','/platform/cashflow','/platform/referrals']},
    {title:t('Keamanan','Security'),paths:['/platform/security','/platform/sessions','/platform/audit']},
    {title:t('Operasional','Operations'),paths:['/platform/health','/platform/ai','/platform/announcements','/platform/maintenance']},
    {title:t('Pengaturan','Settings'),paths:['/platform/sandbox']}
].map(group=>({...group,links:visibleLinks.value.filter(([path])=>group.paths.includes(path))})) : [
    { title: t('RINGKASAN', 'OVERVIEW'), paths: ['/dashboard', '/reports'] },
    { title: t('TRANSAKSI', 'TRANSACTIONS'), paths: ['/pos', '/orders', '/reservations', '/kitchen', '/shifts', '/cashflow', '/tables'] },
    { title: t('KATALOG & STOK', 'CATALOG & STOCK'), paths: ['/products', '/categories', '/subcategories', '/add-ons', '/ingredients', '/recipes', '/packaging', '/assets'] },
    { title: t('PELANGGAN & PROMOSI', 'CUSTOMERS & PROMOTIONS'), paths: ['/customers', '/customer-menu', '/discounts', '/vouchers'] },
    { title: t('ADMINISTRASI', 'ADMINISTRATION'), paths: ['/staff', '/roles', '/subscription', '/merchant/settings'] },
].map(group => ({ ...group, links: visibleLinks.value.filter(([path]) => group.paths.includes(path)) })).filter(group => group.links.length));
</script>

<template>
    <div class="materialize-shell" :class="{'platform-shell':platform}"><ReservationNotifications v-if="!platform"/>
        <VNavigationDrawer v-model="menuOpen" :rail="compact" :width="260" :rail-width="80" class="materialize-navigation">
            <div class="nav-brand">
                <RouterLink v-if="compact" :to="platform ? '/platform/overview' : '/dashboard'" class="collapsed-brand" aria-label="rejify"><LogoMark /></RouterLink>
                <Brand v-else :to="platform ? '/platform/overview' : '/dashboard'" />
                <VBtn v-if="!mobile && !collapsed" icon="ri-menu-fold-line" variant="text" size="small" :aria-label="$ui('Ringkas sidebar')" @click="collapsed = true" />
            </div>
            <div v-if="compact" class="text-center"><VBtn icon="ri-menu-unfold-line" variant="text" size="small" :aria-label="$ui('Perluas sidebar')" @click="collapsed=false" /></div>
            <VList nav density="comfortable" class="sidebar-menu" :class="compact ? 'compact-nav' : 'px-4'">
                <section v-for="group in groups" :key="group.title" class="sidebar-group" :aria-label="$ui((group.title))">
                    <VListSubheader v-if="(!collapsed || mobile) && group.paths[0]!=='/platform/overview'">{{ group.title }}</VListSubheader>
                    <SidebarLink v-for="[path,icon,id,en] in group.links" :key="path" :label="t(id,en)" :compact="compact" :to="path" :active="isActive(path)" :aria-current="isActive(path)?'page':undefined" :prepend-icon="icon" :append-icon="!platform && locked(path)?'ri-lock-line':undefined" color="primary" rounded @click="mobile && (menuOpen=false)"/>
                </section>
            </VList>
        </VNavigationDrawer>
        <VAppBar flat color="transparent" :height="88" class="materialize-topbar" :class="{ 'is-scrolled': scrolled }">
            <div class="materialize-navbar">
                <VBtn icon="ri-menu-line" variant="text" color="secondary" :aria-label="$ui('Buka navigasi')" class="d-lg-none" @click="menuOpen = !menuOpen" />
                <span v-if="platform" class="text-subtitle-1 font-weight-medium">{{$ui("Administrasi platform")}}</span>
                <BranchSwitcher v-else data-tour="store-context" />
                <VSpacer class="d-none d-sm-flex" />
                <VBtn v-if="platform && securityAlert" icon="ri-alarm-warning-line" color="error" to="/platform/security" :aria-label="t('Peringatan keamanan','Security alert')" @click="securityAlert=false" /><OrderNotifications v-if="!platform" /><HelpCenter /><FullscreenToggle /><LanguageMenu />
                <ThemeToggle />
                <AccountMenu />
            </div>
        </VAppBar>
        <VMain>
            <div class="materialize-page" data-tour="page-content"><VAlert v-if="!platform && merchants.context?.account_type==='marketing'" type="info" variant="tonal" class="mb-5">{{t('Anda sedang menggunakan toko demo.','You are using a demo store.')}} <RouterLink to="/marketing">{{t('Kembali ke dashboard marketing','Return to marketing dashboard')}}</RouterLink></VAlert><VAlert v-if="!platform && merchants.context?.owns_active_tenant && merchants.context.entitlements?.reminder_days" type="warning" variant="tonal" class="mb-4">{{t('Langganan berakhir dalam','Subscription expires in')}} {{merchants.context.entitlements.reminder_days}} {{t('hari','days')}} · <RouterLink to="/subscription">{{t('Perpanjang','Renew')}}</RouterLink></VAlert><VAlert v-if="!platform && merchants.context?.sandbox" type="warning" variant="tonal" class="mb-6"><strong>{{$ui("Mode Sandbox")}}</strong> {{$ui("· Data sintetis, AI dan pembayaran disimulasikan.")}} <RouterLink to="/platform/sandbox">{{$ui("Kembali ke super admin")}}</RouterLink></VAlert><VAlert v-if="!platform && merchants.context?.sandbox_maintenance" type="warning" variant="tonal" class="mb-4">{{$ui("Simulasi maintenance sandbox aktif. Transaksi baru diblokir; laporan dan penyelesaian pesanan tetap tersedia.")}}</VAlert><PlatformNotices v-if="!platform"/><VAlert v-if="!platform && merchants.context?.entitlements && !merchants.context.entitlements.active" type="warning" variant="tonal" class="mb-6">{{$ui("Langganan telah berakhir. Data tetap dapat dibaca dan pesanan yang sudah dibayar dapat diselesaikan.")}} <RouterLink v-if="merchants.context.owns_active_tenant" to="/subscription">{{$ui("Perpanjang langganan")}}</RouterLink></VAlert><VAlert v-if="!platform && merchants.error" type="error" variant="tonal" class="mb-6" role="alert">{{$ui("Toko gagal dimuat. Coba pilih kembali atau muat ulang halaman.")}}</VAlert><VCard v-if="!platform && locked(route.path)" class="pa-6"><VCardTitle>{{$ui("Fitur paket Growth dan Pro")}}</VCardTitle><VCardText><p class="mb-5">{{$ui("Upgrade paket untuk menggunakan fitur ini. Data toko Anda tetap tersimpan.")}}</p><VBtn to="/subscription">{{$ui("Bandingkan paket")}}</VBtn></VCardText></VCard><RouterView v-else :key="route.path + ':' + (merchants.context?.active_merchant_id ?? 'platform')" /></div>
            <footer class="materialize-footer text-medium-emphasis">© {{ new Date().getFullYear() }} {{$ui("rejify")}}</footer>
        </VMain>
    </div>
</template>



<style scoped>
.nav-brand{height:84px;padding:16px 0;display:grid;place-items:center}
.nav-brand>.v-btn{top:50%;transform:translateY(-50%);right:6px}
.collapsed-brand{display:grid;place-items:center;width:48px;height:48px}
.sidebar-menu:not(.compact-nav){padding-top:12px!important}
.sidebar-menu:not(.compact-nav) .sidebar-group:first-child{margin-top:0!important;padding-top:0!important}
.sidebar-menu:not(.compact-nav) :deep(.v-list-item-title){white-space:normal;line-height:1.35;overflow-wrap:anywhere}
.sidebar-menu:not(.compact-nav) :deep(.v-list-item__spacer){width:16px}

.compact-nav{display:flex;flex-direction:column;align-items:center;padding:8px 0!important;gap:8px}
.compact-nav .sidebar-group{display:grid;gap:8px;margin:0!important;padding:0!important}
.compact-nav :deep(.v-list-item){width:44px;height:44px;min-height:44px;padding:0!important;margin:0!important;display:grid;grid-template-columns:44px;place-items:center;border-radius:10px!important;position:relative}
.compact-nav :deep(.v-list-item__content),.compact-nav :deep(.v-list-item__spacer){display:none}
.compact-nav :deep(.v-list-item__prepend){grid-column:1;grid-row:1}
.compact-nav :deep(.v-icon){font-size:22px;margin:0!important}
.compact-nav :deep(.v-list-item__append){position:absolute;right:1px;bottom:1px}
.compact-nav :deep(.v-list-item__append .v-icon){font-size:12px}
</style>
