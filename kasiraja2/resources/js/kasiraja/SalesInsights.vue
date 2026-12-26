<script setup lang="ts">
import { apiFetch } from './http';

import {usePreferences} from './preferences';
import EmptyState from './EmptyState.vue';
import TaxSummary from './TaxSummary.vue';
import ProductSalesReport from './ProductSalesReport.vue';
import {useStoreAccess} from './useStoreAccess';
const {can}=useStoreAccess();
import { useLiveFilters } from './useLiveFilters';
import ListPagination from './ListPagination.vue';
import { computed, ref, watch, onMounted, onBeforeUnmount } from 'vue';
import { useMerchantContext } from './merchantContext';
import { saleMoney, saleMethods, saleStatus, orderPaymentLabel } from './salesApi';
import SalesTrend from './SalesTrend.vue';

const pageSize = ref(10);

type Day = { date: string; paid_count: number; orders_count: number; pending_count: number;
    sales_before_tax_minor:number;refund_before_tax_minor:number;net_tax_minor:number;cost_minor:number; unknown_cost_count:number; tax_minor: number; tax_refund_minor: number; collected_minor: number; subtotal_minor: number; discount_minor: number; sales_minor: number; refund_minor: number; net_sales_minor: number;
    income_minor: number; expense_minor: number; net_cashflow_minor: number };
type Insights = { start: string; end: string; timezone: string; daily: Day[]; totals: Day; today?: Day;
    methods: Record<string, { sales_minor: number; refund_minor: number; income_minor: number; expense_minor: number }>;
    active_shifts?: number; low_stock_count?: number; stock_alerts?: { id: number; name: string; kind: string; unit: string; stock_units: number; minimum_stock_units: number }[]; empty_stock_count?: number; empty_stock?: { id: number; name: string; unit: string }[];
    recent_orders?: { id: number; customer_name: string | null; table_name: string | null; total_minor: number; status: string; payment_status: string }[] };
const props = defineProps<{ mode: 'dashboard' | 'reports' }>();
const context = useMerchantContext();
const merchant = computed(() => context.context?.active_merchant_id);
const data = ref<Insights>();
const loading = ref(false);
const exporting = ref(false);
const error = ref('');
const start = ref('');
const end = ref('');
const page = ref(1);
const isReport = computed(() => props.mode === 'reports');
const title = computed(() => isReport.value ? 'Laporan penjualan' : 'Dasbor toko');
const summary = computed(() => isReport.value ? data.value?.totals : data.value?.today);
const days = computed(() => [...(data.value?.daily ?? [])].reverse().slice((page.value - 1) * pageSize.value, page.value * pageSize.value));
const last = computed(() => Math.ceil((data.value?.daily.length ?? 0) / pageSize.value));
let version = 0;
function url(csv = false) {
    const params = new URLSearchParams();
    if (isReport.value && start.value) params.set('start', start.value);
    if (isReport.value && end.value) params.set('end', end.value);
    if (csv) params.set('format', 'csv');
    return '/api/v1/insights/' + merchant.value + '/' + props.mode + '?' + params;
}
async function load() {
    const current = ++version;
    if (!merchant.value) return;
    loading.value = true; error.value = '';
    try {
        const response = await apiFetch(url(), { cache:'no-store', headers: { Accept: 'application/json' } });
        const body = await response.json();
        if (!response.ok) throw new Error(Object.values(body.errors ?? {}).flat().join(' ') || body.message || 'Laporan gagal dimuat.');
        if (version !== current) return;
        data.value = body; start.value = body.start; end.value = body.end; page.value = 1;
    } catch (failure) { if (current === version) error.value = (failure as Error).message; }
    finally { if (current === version) loading.value = false; }
}
watch([merchant, () => props.mode], () => { data.value = undefined; start.value = ''; end.value = ''; void load(); }, { immediate: true });
async function download() {
    if (!merchant.value || loading.value || exporting.value) return;
    exporting.value = true; error.value = '';
    try {
        const response = await apiFetch(url(true), { headers: { Accept: 'text/csv, application/json' } });
        if (!response.ok) { const body = await response.json(); throw new Error(Object.values(body.errors ?? {}).flat().join(' ') || body.message); }
        const blob = URL.createObjectURL(await response.blob());
        const link = document.createElement('a'); link.href = blob; link.download = 'laporan-' + start.value + '-' + end.value + '.csv';
        document.body.append(link); link.click(); link.remove(); setTimeout(() => URL.revokeObjectURL(blob), 1000);
    } catch (failure) { error.value = (failure as Error).message; }
    finally { exporting.value = false; }
}
const cards = computed(() => summary.value ? [
 {label:'Penjualan total',value:saleMoney(summary.value.sales_before_tax_minor),icon:'ri-shopping-bag-3-line',color:'primary'},
 {label:'Modal',value:saleMoney(summary.value.cost_minor),icon:'ri-coins-line',color:'success'},
 {label:'Pengembalian',value:saleMoney(summary.value.refund_before_tax_minor),icon:'ri-refund-2-line',color:'warning'},
 {label:'Penjualan bersih',value:saleMoney(summary.value.net_sales_minor),icon:'ri-line-chart-line',color:'info'},

] : []);
const storeName=computed(()=>context.context?.merchants.find(m=>m.id===merchant.value)?.name??'Toko Anda');
const methodTotal=computed(()=>Object.values(data.value?.methods??{}).reduce((sum,m)=>sum+m.sales_minor,0));
function methodPercent(key:string){return methodTotal.value>0?Math.round((data.value?.methods[key]?.sales_minor??0)*100/methodTotal.value):0;}
function period(days:number){const until=data.value?.end??end.value;if(!until)return;const date=new Date(until+'T12:00:00Z');date.setUTCDate(date.getUTCDate()-days+1);start.value=date.toISOString().slice(0,10);end.value=until;}
function shortDate(value:string){return new Intl.DateTimeFormat(usePreferences().locale==='en'?'en-GB':'id-ID',{day:'numeric',month:'short'}).format(new Date(value+'T12:00:00Z'));}

useLiveFilters([start, end], () => start.value && end.value && start.value <= end.value && load());
function refreshVisible(){if(document.visibilityState==='visible'&&!loading.value)void load();}
onMounted(()=>window.addEventListener('focus',refreshVisible));onBeforeUnmount(()=>window.removeEventListener('focus',refreshVisible));
</script>

<template>
 <section class="insights-page"><header class="insights-heading" data-tour="insights-heading"><div><p class="insights-eyebrow">{{storeName}}</p><h1>{{$ui(title)}}</h1><p v-if="data" class="insights-period"><VIcon icon="ri-calendar-line" size="15"/>{{isReport?shortDate(data.start)+' — '+shortDate(data.end):$ui('Hari ini · ')+shortDate(data.today?.date??data.end)}}<span class="insights-zone">{{data.timezone}}</span></p></div><div class="d-flex flex-wrap ga-3"><VBtn v-if="isReport" variant="tonal" :loading="exporting" :disabled="loading||!data||!can('reports.export')" prepend-icon="ri-download-line" @click="download">{{$ui("Ekspor CSV")}}</VBtn><VBtn v-else-if="can('pos.use')" to="/pos" prepend-icon="ri-shopping-cart-line">{{$ui("Buka kasir")}}</VBtn></div></header>
 <VCard v-if="isReport" class="mb-6" data-tour="report-period"><VCardText><div class="report-filter-heading"><h2 class="text-subtitle-1">{{$ui("Periode laporan")}}</h2><div class="d-flex flex-wrap ga-2"><VBtn size="small" variant="tonal" color="secondary" :disabled="loading" @click="period(7)">{{$ui("7 hari")}}</VBtn><VBtn size="small" variant="tonal" color="secondary" :disabled="loading" @click="period(30)">{{$ui("30 hari")}}</VBtn></div></div><form class="report-filters" @submit.prevent="load"><VTextField v-model="start" type="date" :label="$ui('Dari tanggal')" required :disabled="loading"/><VTextField v-model="end" type="date" :label="$ui('Sampai tanggal')" :min="start" required :disabled="loading"/></form></VCardText></VCard>
 <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{error}}</VAlert><VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memuat ringkasan')" class="mb-6"/>
 <template v-if="data&&summary"><VAlert v-if="summary.unknown_cost_count" type="warning" variant="tonal" class="mb-6">{{$ui("Modal belum mencakup")}} {{summary.unknown_cost_count}} {{$ui("transaksi lama dengan HPP tidak lengkap.")}}</VAlert><div class="insight-metrics" data-tour="insight-metrics"><VCard v-for="card in cards" :key="card.label" class="metric-card"><VCardText><div class="metric-top"><VAvatar :color="card.color" variant="tonal" rounded="lg" size="42"><VIcon :icon="card.icon" size="22"/></VAvatar><span>{{isReport?$ui('Periode terpilih'):$ui('Hari ini')}}</span></div><p>{{$ui(card.label)}}</p><h2>{{card.value}}</h2></VCardText></VCard></div>
 <TaxSummary v-if="merchant && data && can('reports.view')" :merchant="merchant" :start="isReport?data.start:data.end" :end="data.end" :total="summary.net_tax_minor" class="mb-6"/><div v-if="!isReport" class="insight-activity" data-tour="store-activity"><RouterLink v-for="item in [{label:'Belum dibayar',value:summary.pending_count,to:'/orders',icon:'ri-wallet-3-line',color:'warning',permission:'orders.view'},{label:'Shift aktif',value:data.active_shifts,to:'/shifts',icon:'ri-time-line',color:'info',permission:'shifts.view'},{label:'Persediaan habis',value:data.empty_stock_count,to:'/ingredients',icon:'ri-box-3-line',color:'error',permission:'ingredients.view'}]" :key="item.label" :to="can(item.permission)?item.to:'#'" class="activity-link"><VAvatar :color="item.color" variant="tonal" rounded size="36"><VIcon :icon="item.icon" size="20"/></VAvatar><span>{{$ui(item.label)}}</span><strong>{{item.value??0}}</strong><VIcon v-if="can(item.permission)" icon="ri-arrow-right-s-line" size="18"/></RouterLink></div>
 <VRow class="mb-2"><VCol cols="12" lg="8"><div data-tour="sales-trend" class="h-100"><SalesTrend :days="data.daily"/></div></VCol><VCol cols="12" lg="4"><VCard height="100%" class="cash-summary"><VCardText><div class="section-heading"><h2>{{$ui("Arus kas")}} {{isReport?$ui('periode ini'):$ui('hari ini')}}</h2><VIcon icon="ri-exchange-funds-line" color="primary" size="23"/></div><p class="cash-net">{{saleMoney(summary.net_cashflow_minor)}}</p><div class="cash-row"><VAvatar color="success" variant="tonal" size="32"><VIcon icon="ri-arrow-left-down-line" size="18"/></VAvatar><span>{{$ui("Pemasukan")}}</span><strong>{{saleMoney(summary.income_minor)}}</strong></div><div class="cash-row"><VAvatar color="error" variant="tonal" size="32"><VIcon icon="ri-arrow-right-up-line" size="18"/></VAvatar><span>{{$ui("Pengeluaran")}}</span><strong>{{saleMoney(summary.expense_minor)}}</strong></div><div class="cash-discount"><span>{{$ui("Potongan penjualan")}}</span><strong>{{saleMoney(summary.discount_minor)}}</strong></div></VCardText></VCard></VCol></VRow>
 <VRow v-if="!isReport" class="mb-2"><VCol cols="12" lg="7"><VCard height="100%"><VCardText><div class="section-heading"><h2>{{$ui("Pesanan terbaru")}}</h2><VBtn v-if="can('orders.view')" to="/orders" size="small" variant="text">{{$ui("Lihat semua")}}<VIcon end icon="ri-arrow-right-line" size="16"/></VBtn></div><VList class="pa-0 recent-orders"><VListItem v-for="order in data.recent_orders" :key="order.id" :to="can('orders.view')?'/orders':undefined" :title="$ui(('#'+order.id+' · '+(order.customer_name||order.table_name||'Pelanggan umum')))" :subtitle="$ui((saleStatus(order.status)+' · '+orderPaymentLabel(order)))"><template #prepend><VAvatar color="primary" variant="tonal" rounded size="36"><VIcon icon="ri-receipt-line" size="18"/></VAvatar></template><template #append><strong class="text-body-2">{{saleMoney(Number(order.total_minor))}}</strong></template></VListItem></VList><div v-if="!data.recent_orders?.length" class="insight-empty"><VIcon icon="ri-receipt-line" size="32"/><p>{{$ui("Belum ada pesanan hari ini")}}</p></div></VCardText></VCard></VCol><VCol cols="12" lg="5"><VCard height="100%"><VCardText class="stock-card-body"><div class="section-heading"><h2>{{$ui("Persediaan perlu perhatian")}}</h2><VChip v-if="data.stock_alerts?.length" color="warning" variant="tonal" size="small">{{data.stock_alerts.length}} {{$ui("item")}}</VChip></div><VList class="pa-0"><VListItem v-for="item in data.stock_alerts" :key="item.id" :title="item.name" :subtitle="$ui(('Stok '+$number(item.stock_units/10000)+' '+item.unit+' · Min. '+$number(item.minimum_stock_units/10000)))"><template #append><VChip :color="item.stock_units<=0?'error':'warning'" size="x-small" variant="tonal">{{item.stock_units<=0?$ui('Habis'):$ui('Menipis')}}</VChip></template></VListItem></VList><EmptyState v-if="!data.stock_alerts?.length" title="Persediaan dalam kondisi baik" description="Tidak ada persediaan habis atau menipis." icon="ri-checkbox-circle-line"/></VCardText></VCard></VCol></VRow>
 <VCard v-if="isReport" class="mb-6" data-tour="payment-methods"><VCardText><div class="section-heading"><h2>{{$ui("Metode pembayaran")}}</h2><span class="text-caption text-medium-emphasis">{{$ui("Berdasarkan penjualan")}}</span></div><div class="payment-breakdown"><div v-for="(method,index) in saleMethods" :key="method.value" class="payment-method"><div class="d-flex align-center justify-space-between ga-3 mb-4"><VAvatar :color="['primary','info','warning'][index]" variant="tonal" rounded size="38"><VIcon :icon="['ri-money-dollar-circle-line','ri-bank-line','ri-qr-code-line'][index]" size="20"/></VAvatar><span class="text-body-2 text-medium-emphasis">{{methodPercent(method.value)}}%</span></div><h3>{{method.title}}</h3><strong>{{saleMoney(data.methods[method.value]?.sales_minor??0)}}</strong><VProgressLinear :model-value="methodPercent(method.value)" :color="['primary','info','warning'][index]" rounded height="5" class="mt-4"/><p v-if="data.methods[method.value]?.refund_minor" class="text-caption text-medium-emphasis mt-3 mb-0">{{$ui("Pengembalian")}} {{saleMoney(data.methods[method.value].refund_minor)}}</p></div></div></VCardText></VCard>
 <VCard class="mb-6" data-tour="daily-summary"><VCardText class="section-heading mb-0"><h2>{{$ui("Rekap harian")}}</h2><span class="text-caption text-medium-emphasis">{{shortDate(data.start)}} — {{shortDate(data.end)}}</span></VCardText><VTable class="d-none d-md-block"><thead><tr><th class="row-number">{{$ui("No.")}}</th><th>{{$ui("Tanggal")}}</th><th>{{$ui("Transaksi")}}</th><th>{{$ui("Penjualan")}}</th><th>{{$ui("Pengembalian")}}</th><th>{{$ui("Bersih")}}</th><th>{{$ui("Arus kas")}}</th></tr></thead><tbody><tr v-for="(day,index) in days" :key="day.date"><td>{{(page-1)*pageSize+index+1}}</td><td>{{shortDate(day.date)}}</td><td>{{$number(day.paid_count)}}</td><td class="text-no-wrap">{{saleMoney(day.sales_before_tax_minor)}}</td><td class="text-no-wrap">{{saleMoney(day.refund_before_tax_minor)}}</td><td class="text-no-wrap font-weight-medium">{{saleMoney(day.net_sales_minor)}}</td><td class="text-no-wrap">{{saleMoney(day.net_cashflow_minor)}}</td></tr></tbody></VTable><VExpansionPanels variant="accordion" class="d-md-none"><VExpansionPanel v-for="day in days" :key="day.date" elevation="0"><VExpansionPanelTitle><span>{{shortDate(day.date)}}</span><strong class="ms-auto me-3">{{saleMoney(day.net_sales_minor)}}</strong></VExpansionPanelTitle><VExpansionPanelText><dl class="record-details"><dt>{{$ui("Transaksi lunas")}}</dt><dd>{{day.paid_count}}</dd><dt>{{$ui("Penjualan")}}</dt><dd>{{saleMoney(day.sales_before_tax_minor)}}</dd><dt>{{$ui("Pengembalian")}}</dt><dd>{{saleMoney(day.refund_before_tax_minor)}}</dd><dt>{{$ui("Arus kas")}}</dt><dd>{{saleMoney(day.net_cashflow_minor)}}</dd></dl></VExpansionPanelText></VExpansionPanel></VExpansionPanels><ListPagination :page-size="pageSize" @update:page-size="pageSize=$event;page=1" v-model="page" :length="last" :disabled="loading"/></VCard>
 </template><ProductSalesReport v-if="mode==='reports'"/></section>
</template>
<style scoped>
.tax-details{display:flex;align-items:center;flex-wrap:wrap;gap:16px 24px;padding:16px 20px;font-size:13px}.tax-details span{display:flex;gap:12px}.tax-details b{font-weight:500}.insights-heading{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:28px}.insights-eyebrow{font-size:11px;text-transform:uppercase;letter-spacing:.08em;font-weight:600;color:rgb(var(--v-theme-primary));margin:0 0 6px}.insights-heading h1{font-size:clamp(22px,3vw,28px);font-weight:650;margin:0 0 10px}.insights-period{display:flex;align-items:center;flex-wrap:wrap;gap:8px;font-size:12px;color:rgba(var(--v-theme-on-surface),.6);margin:0}.insights-zone{padding-inline-start:8px;border-inline-start:1px solid rgba(var(--v-border-color),var(--v-border-opacity))}.insight-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:24px;margin-bottom:24px}.metric-card{border:1px solid rgba(var(--v-border-color),.07)}.metric-top{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px}.metric-top>span{font-size:10px;color:rgba(var(--v-theme-on-surface),.45)}.metric-card p{font-size:13px;color:rgba(var(--v-theme-on-surface),.65);margin:0 0 6px}.metric-card h2{font-size:clamp(20px,2vw,26px);font-weight:600;letter-spacing:-.03em;overflow-wrap:anywhere}.insight-activity{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:24px;margin-bottom:24px}.activity-link{display:flex;align-items:center;gap:12px;padding:16px 18px;background:rgb(var(--v-theme-surface));border-radius:12px;text-decoration:none;color:inherit;border:1px solid rgba(var(--v-border-color),var(--v-border-opacity))}.activity-link>span{font-size:13px}.activity-link>strong{font-size:20px;margin-inline-start:auto}.section-heading{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:22px}.section-heading h2{font-size:16px;font-weight:600;margin:0}.cash-net{font-size:30px;font-weight:600;letter-spacing:-.03em;margin:24px 0}.cash-row{display:flex;align-items:center;gap:10px;margin-top:20px;font-size:13px}.cash-row>span{color:rgba(var(--v-theme-on-surface),.65)}.cash-row>strong{margin-inline-start:auto;font-weight:500}.cash-discount{display:flex;justify-content:space-between;gap:12px;font-size:12px;border-top:1px dashed rgba(var(--v-border-color),var(--v-border-opacity));padding-top:20px;margin-top:24px;color:rgba(var(--v-theme-on-surface),.6)}.cash-discount strong{font-weight:500}.recent-orders :deep(.v-list-item){padding:14px 0}.recent-orders :deep(.v-list-item__prepend){padding-inline-end:12px}.insight-empty{text-align:center;padding:35px 12px;color:rgba(var(--v-theme-on-surface),.5);font-size:13px}.insight-empty p{margin:12px 0 0}.payment-breakdown{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:24px}.payment-method{border:1px solid rgba(var(--v-border-color),var(--v-border-opacity));padding:18px;border-radius:12px}.payment-method h3{font-size:13px;margin:0 0 8px;font-weight:500}.payment-method>strong{font-size:20px;font-weight:600}.report-filters :deep(.v-input){max-width:none;width:100%;min-width:0}.report-filter-heading{display:flex;justify-content:space-between;gap:16px;align-items:center;margin-bottom:22px}.report-filters{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:24px}@media(max-width:1100px){.insight-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.insight-activity{gap:12px}.activity-link{padding:14px;gap:8px}.activity-link>span{font-size:11px}}@media(max-width:599px){.tax-details{display:flex;align-items:center;flex-wrap:wrap;gap:16px 24px;padding:16px 20px;font-size:13px}.tax-details span{display:flex;gap:12px}.tax-details b{font-weight:500}.insights-heading{align-items:flex-start;flex-direction:column;gap:16px}.insight-metrics{gap:12px}.metric-top{margin-bottom:16px}.metric-top>span{display:none}.metric-card :deep(.v-card-text){padding:18px 14px}.metric-card h2{font-size:19px}.metric-card p{font-size:11px}.insight-activity{grid-template-columns:1fr;gap:10px}.activity-link>span{font-size:13px}.payment-breakdown,.report-filters{grid-template-columns:1fr;gap:16px}.cash-net{font-size:26px}}
</style>

<style scoped>.stock-card-body{display:flex;flex-direction:column;height:100%;min-height:320px}.stock-card-body .empty-state{flex:1}</style>
