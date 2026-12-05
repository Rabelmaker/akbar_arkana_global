<script setup lang="ts">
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
const isActive = (path: string) => route.path === path || route.path.startsWith(path + '/');
const featurePaths:Record<string,string>={'/ingredients':'recipes','/recipes':'recipes','/discounts':'promotions','/vouchers':'promotions'};
const locked=(path:string)=>!!merchants.context?.entitlements?.features && !!featurePaths[path] && !merchants.context.entitlements.features.includes(featurePaths[path]);

const merchants = useMerchantContext();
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
    if (!props.platform) void merchants.request();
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
    ['/subscription','ri-vip-crown-line','Langganan & pembayaran','Subscription & payments'],
    ['/merchant/settings', 'ri-settings-4-line', 'Pengaturan toko', 'Store settings', 'settings.view'],
];
const visibleLinks = computed(() => props.platform ? [
    ['/platform/overview','ri-dashboard-line','Ringkasan platform','Platform overview'],
    ['/platform/ai','ri-robot-2-line','Asisten AI','AI assistant'],
    ['/platform/seo','ri-global-line','SEO & situs publik','SEO & public website'],
    ['/platform/trial','ri-gift-line','Trial gratis','Free trial'],
    ['/platform/maintenance','ri-tools-line','Maintenance','Maintenance'],
    ['/platform/announcements','ri-megaphone-line','Pengumuman','Announcements'],
    ['/platform/audit','ri-shield-check-line','Audit platform','Platform audit'],
    ['/platform/sandbox','ri-flask-line','Sandbox toko','Store sandbox'],
    ['/platform/payments','ri-bank-card-line','Pembayaran gateway','Gateway payments'],
    ['/platform/tenants', 'ri-store-2-line', 'Langganan tenant', 'Tenant subscriptions'],
    ['/platform/branches', 'ri-building-2-line', 'Manajemen toko', 'Store management'],
    ['/platform/plans', 'ri-vip-crown-line', 'Paket langganan', 'Subscription plans'],
    ['/platform/history', 'ri-history-line', 'Riwayat dan audit', 'History and audit'],
    ['/platform/reports', 'ri-bar-chart-box-line', 'Laporan langganan', 'Subscription reports'],
    ['/platform/cashflow', 'ri-exchange-dollar-line', 'Cashflow platform', 'Platform cashflow'],
    ['/platform/referrals', 'ri-share-forward-line', 'Referral', 'Referrals'],
] : links.filter(([, , , , permission]) => !permission || (merchants.context ? merchants.context.permissions.some((granted) => granted === permission || (permission === 'staff.view' && ['staff.create','staff.manage','roles.view','roles.manage'].includes(granted))) : permission !== 'staff.manage')));
const groups = computed(() => props.platform ? [{title:'RINGKASAN',paths:['/platform/overview']},{title:'MERCHANT',paths:['/platform/tenants','/platform/branches']},{title:'LANGGANAN & KEUANGAN',paths:['/platform/plans','/platform/trial','/platform/payments','/platform/history','/platform/reports','/platform/cashflow','/platform/referrals']},{title:'OPERASIONAL',paths:['/platform/announcements','/platform/maintenance','/platform/audit','/platform/sandbox']},{title:'PENGATURAN PLATFORM',paths:['/platform/ai','/platform/seo']}].map(group=>({...group,links:visibleLinks.value.filter(([path])=>group.paths.includes(path))})) : [
    { title: t('RINGKASAN', 'OVERVIEW'), paths: ['/dashboard', '/reports'] },
    { title: t('TRANSAKSI', 'TRANSACTIONS'), paths: ['/pos', '/orders', '/reservations', '/kitchen', '/shifts', '/cashflow', '/tables'] },
    { title: t('KATALOG & STOK', 'CATALOG & STOCK'), paths: ['/products', '/categories', '/subcategories', '/add-ons', '/ingredients', '/recipes', '/packaging', '/assets'] },
    { title: t('PELANGGAN & PROMOSI', 'CUSTOMERS & PROMOTIONS'), paths: ['/customers', '/customer-menu', '/discounts', '/vouchers'] },
    { title: t('ADMINISTRASI', 'ADMINISTRATION'), paths: ['/staff', '/roles', '/subscription', '/merchant/settings'] },
].map(group => ({ ...group, links: visibleLinks.value.filter(([path]) => group.paths.includes(path)) })).filter(group => group.links.length));
</script>

<template>
    <div class="materialize-shell"><ReservationNotifications v-if="!platform"/>
        <VNavigationDrawer v-model="menuOpen" :rail="collapsed && !mobile" :width="260" :rail-width="80" class="materialize-navigation">
            <div class="nav-brand">
                <VBtn v-if="collapsed && !mobile" variant="text" class="collapsed-brand" aria-label="Perluas sidebar" @click="collapsed=false"><LogoMark /></VBtn><Brand v-else />
                <VBtn v-if="!collapsed || mobile" :icon="collapsed ? 'ri-record-circle-line' : 'ri-checkbox-blank-circle-line'" variant="text" size="small" aria-label="Ringkas sidebar" @click="collapsed = !collapsed" />
            </div>
            <VList nav density="comfortable" class="sidebar-menu px-4">
                <section v-for="group in groups" :key="group.title" class="sidebar-group" :aria-label="group.title">
                    <VListSubheader v-if="!collapsed || mobile">{{ group.title }}</VListSubheader>
                    <VListItem v-for="[path, icon, id, en] in group.links" :key="path" :to="path" :active="isActive(path)" :aria-current="isActive(path) ? 'page' : undefined" :prepend-icon="icon" :append-icon="!platform && locked(path)?'ri-lock-line':undefined" :title="t(id, en)" :aria-label="t(id, en)" color="primary" rounded @click="mobile && (menuOpen = false)" />
                </section>
            </VList>
        </VNavigationDrawer>
        <VAppBar flat color="transparent" :height="88" class="materialize-topbar" :class="{ 'is-scrolled': scrolled }">
            <div class="materialize-navbar">
                <VBtn icon="ri-menu-line" variant="text" color="secondary" aria-label="Buka navigasi" class="d-lg-none" @click="menuOpen = !menuOpen" />
                <span v-if="platform" class="text-subtitle-1 font-weight-medium">Administrasi platform</span>
                <BranchSwitcher v-else data-tour="store-context" />
                <VSpacer class="d-none d-sm-flex" />
                <OrderNotifications v-if="!platform" /><HelpCenter /><FullscreenToggle /><LanguageMenu />
                <ThemeToggle />
                <AccountMenu />
            </div>
        </VAppBar>
        <VMain>
            <div class="materialize-page" data-tour="page-content"><VAlert v-if="!platform && merchants.context?.sandbox" type="warning" variant="tonal" class="mb-6"><strong>Mode Sandbox</strong> · Data sintetis, AI dan pembayaran disimulasikan. <RouterLink to="/platform/sandbox">Kembali ke super admin</RouterLink></VAlert><VAlert v-if="!platform && merchants.context?.sandbox_maintenance" type="warning" variant="tonal" class="mb-4">Simulasi maintenance sandbox aktif. Transaksi baru diblokir; laporan dan penyelesaian pesanan tetap tersedia.</VAlert><PlatformNotices v-if="!platform"/><VAlert v-if="!platform && merchants.context?.entitlements && !merchants.context.entitlements.active" type="warning" variant="tonal" class="mb-6">Langganan telah berakhir. Data tetap dapat dibaca dan pesanan yang sudah dibayar dapat diselesaikan. <RouterLink v-if="merchants.context.owns_active_tenant" to="/subscription">Perpanjang langganan</RouterLink></VAlert><VAlert v-if="!platform && merchants.error" type="error" variant="tonal" class="mb-6" role="alert">Toko gagal dimuat. Coba pilih kembali atau muat ulang halaman.</VAlert><VCard v-if="!platform && locked(route.path)" class="pa-6"><VCardTitle>Fitur paket Growth dan Pro</VCardTitle><VCardText><p class="mb-5">Upgrade paket untuk menggunakan fitur ini. Data toko Anda tetap tersimpan.</p><VBtn to="/subscription">Bandingkan paket</VBtn></VCardText></VCard><RouterView v-else :key="route.path + ':' + (merchants.context?.active_merchant_id ?? 'platform')" /></div>
            <footer class="materialize-footer text-medium-emphasis">© {{ new Date().getFullYear() }} KasirAja</footer>
        </VMain>
    </div>
</template>



<style scoped>.nav-brand > .collapsed-brand { position:static; width:56px; height:76px; padding:6px; }</style>
