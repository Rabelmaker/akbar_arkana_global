<script setup lang="ts"> 
import Brand from './Brand.vue';

import ItemReadiness from './ItemReadiness.vue';
import PlatformNotices from "./PlatformNotices.vue";
import ProductGallery from "./ProductGallery.vue";
import DigitalReceipt from "./DigitalReceipt.vue";
import OrderProgress from './OrderProgress.vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { customerApi, type SelfOrder } from './customerApi';
import { saleMoney } from './salesApi';
import { removeGuestOrder } from './guestOrderStorage';
import CustomerOrderHistory from './CustomerOrderHistory.vue';
import CustomerPayment from './CustomerPayment.vue';
import GatewayPayment from './GatewayPayment.vue';
import SplitBill from './SplitBill.vue';
import FullscreenToggle from './FullscreenToggle.vue';
import ThemeToggle from './ThemeToggle.vue';
import LanguageMenu from './LanguageMenu.vue';
import { usePreferences } from './preferences';
const route=useRoute(), preferences=usePreferences();
const record=ref<SelfOrder>(), error=ref(''), loading=ref(false), clock=ref(Date.now());
const accountMode=computed(()=>route.path.startsWith('/customer-order/'));
const ownerToken=computed(()=>accountMode.value?record.value?.tracking_url?.split('/').pop():String(route.params.token));
const partMode=computed(()=>route.path.startsWith('/pay-part/'));
const part=computed(()=>partMode.value?record.value?.parts[0]:undefined);
const remaining=computed(()=>{const v=record.value?.reservation_deadline;if(!v)return '';const seconds=Math.max(0,Math.ceil((new Date(v.replace(' ','T')+'Z').getTime()-clock.value)/1000));return Math.floor(seconds/60)+':'+String(seconds%60).padStart(2,'0');});
let timer:ReturnType<typeof setTimeout>|undefined, version=0, active=true;
const tick=setInterval(()=>clock.value=Date.now(),1000);
async function load() { const current=++version; loading.value=true; try {const data=await customerApi(accountMode.value?'/api/v1/customer/'+route.params.token+'/orders/'+route.params.order:'/api/v1/'+(partMode.value?'pay-part/':'self-order/')+route.params.token);if(current!==version||!active)return;record.value=data;error.value='';if(!data.customer_authenticated&&['completed','cancelled'].includes(data.status)&&data.tracking_url)removeGuestOrder(data.tracking_url);if(!partMode.value)for(const p of data.parts)localStorage.setItem('kasiraja.part-owner.'+p.token,data.tracking_url);}catch(e){error.value=(e as Error).message;}finally{loading.value=false;clearTimeout(timer);if(active&&!['completed','cancelled'].includes(record.value?.status??''))timer=setTimeout(()=>{void load();},document.hidden?15000:5000);} }
watch(()=>[route.params.token,route.params.order],()=>{record.value=undefined;void load();},{immediate:true});
function resume() { if (!document.hidden) void load(); }
document.addEventListener('visibilitychange', resume);
onBeforeUnmount(()=>{document.removeEventListener('visibilitychange', resume);active=false;++version;clearTimeout(timer);clearInterval(tick);});
const backUrl=computed(()=>partMode.value?localStorage.getItem('kasiraja.part-owner.'+route.params.token):null);
</script>
<template><main class="public-menu tracking-page"><PlatformNotices customer/><header class="public-menu-header"><Brand compact /><div class="d-flex align-center flex-wrap justify-end ga-2 tracking-header-actions"><CustomerOrderHistory v-if="record?.merchant_id && record.menu_url && !record.customer_authenticated" :merchant="record.merchant_id" :token="record.menu_url.split('/').pop() ?? ''" /><FullscreenToggle /><LanguageMenu /><ThemeToggle /></div></header><div class="page-heading"><div><h1 class="text-h5">{{ partMode ? $ui('Pembayaran tagihan') : $ui('Pesanan Anda') }} {{ record ? '#'+record.id : '' }}</h1><p v-if="record" class="text-body-2 text-medium-emphasis mt-2 mb-0">{{ record.table_name ?? $ui('Bawa pulang') }}</p></div></div><VAlert v-if="error" type="error" variant="tonal" class="mb-6">{{ error }}</VAlert><template v-if="record"><OrderProgress :status="record.status" :payment="record.payment_status" :gateway="record.gateway_enabled" :locked="record.gateway_enabled ? !!record.gateway_paid : record.hold_locked" :rejected="record.parts.some(p=>p.status==='rejected')" :remaining="record.reservation_deadline?remaining:''" />
<p v-if="record.payment_status==='paid'&&record.preparation" class="my-4">{{$ui('Porsi siap')}}: {{record.preparation.ready_quantity}} / {{record.preparation.quantity}}</p><VRow><VCol cols="12" md="7"><VCard class="mb-6" data-tour="order-details"><VCardTitle>{{$ui("Rincian pesanan")}}</VCardTitle><VCardText><VSheet v-for="line in record.lines" :key="line.id" border rounded class="pa-4 mb-4"><div class="d-flex justify-space-between ga-4"><ProductGallery v-if="line.gallery_url" :url="line.gallery_url" :variant="line.variant_id" :name="line.product_name" compact/><strong>{{ line.product_name }} × {{ line.quantity }}</strong><span class="text-no-wrap">{{ saleMoney(line.total_minor) }}</span></div><p v-if="line.variant_name" class="text-body-2 mt-2 mb-0">{{$ui("Varian:")}} {{ line.variant_name }}</p><p v-if="line.packaging_name" class="text-body-2 mt-2 mb-0">{{$ui("Kemasan:")}} {{ line.packaging_name }}</p><p v-for="(addon,index) in line.addons" :key="index" class="text-body-2 mt-2 mb-0">+ {{ addon.name }}</p><ItemReadiness v-if="record.payment_status==='paid'" :ready="line.ready_quantity" :quantity="line.quantity" class="mt-3"/><small class="d-block text-medium-emphasis mt-2">{{ saleMoney(line.unit_minor) }} {{$ui("per porsi")}}</small></VSheet><dl class="record-details mt-6"><dt>{{$ui("Subtotal")}}</dt><dd>{{ saleMoney(record.subtotal_minor) }}</dd><template v-if="record.discount_minor"><dt>{{$ui("Potongan")}}</dt><dd>−{{ saleMoney(record.discount_minor) }}</dd></template><template v-if="record.tax_rate_bps"><dt>{{$ui("Pajak")}} {{ record.tax_rate_bps/100 }}%</dt><dd>{{ saleMoney(record.tax_minor) }}</dd></template><dt>{{$ui("Total pesanan")}}</dt><dd><strong>{{ saleMoney(record.total_minor) }}</strong></dd></dl><p v-if="record.notes" class="text-body-2 mt-5 mb-0">{{$ui("Catatan:")}} {{ record.notes }}</p></VCardText></VCard></VCol><VCol id="order-payment" cols="12" md="5" data-tour="order-payment"><GatewayPayment v-if="record.gateway_enabled && ownerToken && record.payment_status!=='paid'" :token="ownerToken" :paid="record.gateway_paid" :sandbox="record.sandbox"/><SplitBill v-else-if="!partMode && (!accountMode || record.origin === 'public') && ownerToken" :order="record" :token="ownerToken" @updated="load" /><VAlert v-else-if="accountMode" type="info" variant="tonal">{{ record.payment_status === 'paid' ? $ui('Pembayaran sudah lunas. Pantau perkembangan pesanan di atas.') : $ui('Pembayaran pesanan ini ditangani oleh kasir.') }}</VAlert><VCard v-else-if="part"><VCardTitle>{{ part.label }}</VCardTitle><VCardText><CustomerPayment :part="part" :order-status="record.status" @updated="load" /></VCardText></VCard></VCol></VRow><div class="d-flex ga-3 flex-wrap mt-6"><VBtn v-if="record.menu_url" :href="record.menu_url" variant="tonal" prepend-icon="ri-add-line">{{$ui("Pesan lagi")}}</VBtn><VBtn v-if="backUrl" :href="backUrl" variant="tonal" color="secondary">{{$ui("Kembali ke pesanan")}}</VBtn><DigitalReceipt v-if="record.bill_url" :url="record.bill_url" /></div></template></main></template>
<style scoped>.tracking-page{max-width:1100px}.tracking-header-actions{align-items:center}.tracking-header-actions :deep(.customer-history-trigger){margin:0;align-self:center}.tracking-page :deep(.public-menu-header){align-items:center}</style>
