<script setup lang="ts"> 
import Brand from './Brand.vue';

import { apiFetch } from './http';

import {useDisplay} from 'vuetify';
import PaymentSummary from './PaymentSummary.vue';
import CustomerReservations from './CustomerReservations.vue';
import PromotionSummary from './PromotionSummary.vue';
import PlatformNotices from "./PlatformNotices.vue";
import ProductGallery from "./ProductGallery.vue";
import VoucherPicker from "./VoucherPicker.vue";
import MenuProductCard from "./MenuProductCard.vue";
import AiWaiter from './AiWaiter.vue';
import { useLiveFilters } from './useLiveFilters';
import CustomerOrderHistory from './CustomerOrderHistory.vue';
import CustomerAccount from './CustomerAccount.vue';
import { customerApi, type PublicCustomer } from './customerApi';
import { notify } from './alerts';
import CatalogCategories from './CatalogCategories.vue';
import ListPagination from './ListPagination.vue';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { usePreferences } from './preferences';
import FullscreenToggle from './FullscreenToggle.vue';
import ThemeToggle from './ThemeToggle.vue';
import LanguageMenu from './LanguageMenu.vue';
import FormDialog from './materialize/FormDialog.vue';
import { saleMoney, type SaleProduct } from './salesApi';
import { saleRequestKey } from './salesApi';
const pageSize = ref(12);
const {smAndDown}=useDisplay(),menuDrawer=ref(false);


type PublicProduct = Omit<SaleProduct, 'sku'>;
const route = useRoute(), router = useRouter();
watch(()=>route.params.token,()=>menuDrawer.value=false);
const selectionQuote=ref<any>();
const cartOpen=ref(false),cartQuote=ref<any>(),cartQuoteError=ref(''),cartQuotePending=ref(false);
const automaticTotal=ref<number|null>(null);
const checkoutOpen=ref(false), merchantId=ref(0), qrisAvailable=ref(true);
const accountRef=ref<any>(),reservationRef=ref<any>(),pendingReservation=ref(false);
function reservationLogin(){pendingReservation.value=true;accountRef.value?.show();}
const customer = ref<PublicCustomer | null>(null), voucherCode = ref(''), rewardVoucher = ref<number | null>(null), wallet = ref<any>(), review = ref(false), quoted = ref<any>();
const tables = ref<{id:number;name:string}[]>([]), tableId = ref<number | null>(null), lockedTable = ref<number | null>(null), fulfillment = ref('takeaway');
async function accountChanged(value: PublicCustomer | null) { customer.value = value; rewardVoucher.value = null; quoted.value = undefined; review.value = false; if(value){customerName.value = value.name;if(pendingReservation.value){pendingReservation.value=false;setTimeout(()=>reservationRef.value?.show(),0);}}else{wallet.value=undefined;} } const preferences = usePreferences(); const { t } = preferences;
const products = ref<PublicProduct[]>([]); const categories = ref<{ id: number; name: string; parent_id: number | null }[]>([]);
const branch = ref(''); const table = ref<string | null>(null); const search = ref(''); const category = ref<number | null>(null); const subcategory = ref<number | null>(null), taxRate = ref(0);
const packages = computed(() => selected.value?.variants.find(item => item.id === variant.value)?.packaging ?? selected.value?.packaging ?? []);

const loading = ref(false); const error = ref(''); const page = ref(1); const last = ref(1);
const selected = ref<PublicProduct>(); const open = ref(false); const variant = ref<number | null>(null); const addons = ref<number[]>([]);
const packaging = computed(() => packages.value[0]?.id ?? null);
type CartLine = { key: string; product_id: number; product_name: string; variant_id: number | null; packaging_id: number | null; addon_ids: number[]; quantity: number; unit_minor: number; description: string };
const cart = ref<CartLine[]>([]); const quantity = ref(1); const selectionError = ref('');
const customerName = ref(''); const notes = ref(''); const saving = ref(false); const orderError = ref(''); const tracking = ref('');
const subtotal = computed(() => cart.value.reduce((sum, line) => sum + line.unit_minor * line.quantity, 0));
const tax = computed(() => Math.floor((subtotal.value * taxRate.value + 5000) / 10000));
const total = computed(() => subtotal.value + tax.value);
let previousPayload = ''; let requestId = '';
const price = computed(() => selected.value ? (packages.value.find(item => item.id === packaging.value)?.price_minor ?? selected.value.variants.find(item => item.id === variant.value)?.price_minor ?? selected.value.price_minor) + (packages.value.find(item => item.id === packaging.value)?.extra_price_minor ?? 0)
    + selected.value.groups.flatMap(group => group.options).filter(item => addons.value.includes(item.id)).reduce((sum, item) => sum + item.price_minor, 0) : 0);
let version = 0;
async function load(target = 1) {
    const current = ++version; loading.value = true; error.value = '';
    try {
        const params = new URLSearchParams({ per_page: String(pageSize.value), page: String(target), fulfillment:fulfillment.value, q: search.value ?? '' });
        if (subcategory.value !== null) params.set('subcategory_id', String(subcategory.value));
        if (category.value !== null) params.set('category_id', String(category.value));
        const response = await apiFetch('/api/v1/menu/' + route.params.token + '?' + params, { headers: { Accept: 'application/json' }, referrerPolicy: 'no-referrer' });
        const data = await response.json();
        if (!response.ok) throw new Error(response.status === 404 ? t('Menu tidak tersedia. Minta QR terbaru kepada kasir.', 'This menu is unavailable. Ask the cashier for the latest QR.') : Object.values(data.errors ?? {}).flat().join(' ') || t('Menu gagal dimuat.', 'Unable to load menu.'));
        if (current !== version) return;
        merchantId.value=data.merchant_id; qrisAvailable.value=data.qris_available; taxRate.value = data.tax.tax_rate_bps; tables.value=data.tables; lockedTable.value=data.locked_table_id; if(lockedTable.value){tableId.value=lockedTable.value;fulfillment.value='dine_in';} branch.value = data.branch.name; table.value = data.table; products.value = data.products.data; categories.value = data.categories; page.value = data.products.current_page; last.value = data.products.last_page;
        if(data.ai_translations) void customerApi(`/api/v1/menu/${route.params.token}/ai/translations`,{product_ids:products.value.map(p=>p.id),locale:preferences.locale},'POST').then(result=>{if(current!==version)return;preferences.catalog={...preferences.catalog,...(result.texts??{})};products.value=products.value.map(p=>({...p,name:result.translations[p.id+'.name']??p.name,description:result.translations[p.id+'.description']??p.description}));}).catch(()=>{});
    } catch (failure) { if (current === version) { error.value = (failure as Error).message; products.value = []; } }
    finally { if (current === version) loading.value = false; }
}
watch(fulfillment,async()=>{review.value=false;quoted.value=undefined;await load();if(cart.value.length){try{const q=await customerApi('/api/v1/menu/'+route.params.token+'/quote',checkoutBody(),'POST');q.lines.forEach((l:any,i:number)=>{cart.value[i].unit_minor=l.unit_minor;cart.value[i].packaging_id=l.packaging_item_id;cart.value[i].description=[l.packaging_name,l.variant_name,...(typeof l.addons==='string'?JSON.parse(l.addons):l.addons??[]).map((a:any)=>a.name)].filter(Boolean).join(' · ');});orderError.value='Jenis pesanan berubah. Periksa kemasan dan total terbaru.';}catch(e){orderError.value=(e as Error).message;}}});
watch(() => preferences.locale, () => void load(page.value));
watch(() => route.params.token, () => { open.value = false; cart.value = []; tracking.value = localStorage.getItem('kasiraja.customer-order.' + route.params.token) ?? ''; void load(); }, { immediate: true });
function inspect(product: PublicProduct) { selected.value = product; variant.value = null; addons.value = []; quantity.value = 1; selectionError.value = ''; open.value = true; }
async function addRecommendation(id:number) {
 try {
  const token=String(route.params.token);
  const result=await customerApi('/api/v1/menu/'+token+'?product_id='+id);
  if(token!==String(route.params.token))return;
  const product:PublicProduct|undefined=result.products.data.find((p:PublicProduct)=>p.id===id);
  if(!product)throw new Error('Menu ini tidak tersedia. Silakan pilih menu lain.');
  inspect(product);
  if(!product.has_variants && !product.groups.length){add();cartOpen.value=true;}
 }catch(e){await notify('error',(e as Error).message);}
}
function add() {
    if (!selected.value) return;
    if(selected.value.packaging_ready===false){selectionError.value=selected.value.unavailable_reason??'Perlu pengaturan kemasan';return;}
    if (selected.value.has_variants && !variant.value) { selectionError.value = 'Pilih varian aktif.'; return; }
    if (packages.value.length && !packaging.value) { selectionError.value = 'Pilih kemasan.'; return; }
    for (const group of selected.value.groups) {
        const count = group.options.filter(option => addons.value.includes(option.id)).length;
        if (count < group.min_selections || count > group.max_selections) { selectionError.value = 'Pilih ' + group.min_selections + '–' + group.max_selections + ' opsi untuk ' + group.name; return; }
    }
    const ids = [...addons.value].sort((a, b) => a - b); const key = JSON.stringify([selected.value.id, variant.value, ids, packaging.value]);
    const existing = cart.value.find(line => line.key === key);
    if ((existing?.quantity ?? 0) + quantity.value > 20 || (!existing && cart.value.length >= 20)) { selectionError.value = 'Maksimal 20 item dan 20 porsi per pilihan.'; return; }
    if (existing) existing.quantity += quantity.value;
    else cart.value.push({ key, product_id: selected.value.id, product_name: selected.value.name, variant_id: variant.value, packaging_id: packaging.value,
        addon_ids: ids, quantity: quantity.value, unit_minor: price.value,
        description: [packages.value.find(item => item.id === packaging.value)?.name, selected.value.variants.find(item => item.id === variant.value)?.name, ...selected.value.groups.flatMap(group => group.options).filter(item => ids.includes(item.id)).map(item => item.name)].filter(Boolean).join(' · ') });
    open.value = false; orderError.value = '';
}
function checkoutBody() { return { customer_name: customer.value?.name ?? customerName.value.trim(), fulfillment: fulfillment.value, table_id: tableId.value, notes: notes.value.trim() || null, voucher_code: voucherCode.value.trim().toUpperCase() || null, reward_voucher_id: rewardVoucher.value, items: cart.value.map(line => ({product_id:line.product_id,variant_id:line.variant_id,packaging_id:line.packaging_id,addon_ids:line.addon_ids,quantity:line.quantity})) }; }
async function reviewOrder() { if(!cart.value.length || saving.value)return; saving.value=true; try {const body=checkoutBody();quoted.value=await customerApi('/api/v1/menu/'+route.params.token+'/quote',body,'POST');automaticTotal.value=null;if(body.voucher_code||body.reward_voucher_id){const auto=await customerApi('/api/v1/menu/'+route.params.token+'/quote',{...body,voucher_code:null,reward_voucher_id:null},'POST');automaticTotal.value=auto.total_minor;}review.value=true;}catch(e){await notify('error',(e as Error).message);}finally{saving.value=false;} }
async function submitOrder() {
 if(!quoted.value || saving.value)return;
 const body={...checkoutBody(),expected_total_minor:quoted.value.total_minor,expected_gift_signature:quoted.value.gift_signature??null};const fingerprint=JSON.stringify(body);if(previousPayload!==fingerprint){requestId=saleRequestKey();previousPayload=fingerprint;}
 saving.value=true;
 try {const order=await customerApi('/api/v1/menu/'+route.params.token+'/checkout',{...body,request_id:requestId},'POST');tracking.value=order.tracking_url;try { for(const key of ['kasiraja.guest-orders.'+route.params.token,'kasiraja.orders.merchant.'+merchantId.value]) { const raw=JSON.parse(localStorage.getItem(key)??'[]'); const previous=Array.isArray(raw)?raw:[];localStorage.setItem(key,JSON.stringify([order.tracking_url,...previous.filter((u:string)=>u!==order.tracking_url)].slice(0,30)));}localStorage.setItem('kasiraja.customer-order.'+route.params.token,order.tracking_url); } catch {} checkoutOpen.value=false;cart.value=[];await router.push(new URL(order.tracking_url).pathname);}
 catch(e){const failure=e as Error & {detail?:any};if(failure.detail?.code==='sale_price_changed'){quoted.value=undefined;review.value=false;}await notify('error',failure.message);}finally{saving.value=false;}
}

useLiveFilters([search, category, subcategory], () => load());
watch(checkoutOpen, value => { if (!value) { review.value = false; quoted.value = undefined; } });
watch(() => JSON.stringify(cart.value), () => { review.value = false; quoted.value = undefined; });

let selectionVersion=0;let selectionTimer:ReturnType<typeof setTimeout>;
watch(()=>JSON.stringify([selected.value?.id,variant.value,packaging.value,addons.value,quantity.value]),()=>{selectionQuote.value=undefined;const v=++selectionVersion;clearTimeout(selectionTimer);const p=selected.value;if(!p||(p.has_variants&&!variant.value)||(packages.value.length&&!packaging.value)||p.groups.some(g=>g.options.filter(o=>addons.value.includes(o.id)).length<g.min_selections))return;selectionTimer=setTimeout(async()=>{try{const q=await customerApi('/api/v1/menu/'+route.params.token+'/quote',{fulfillment:fulfillment.value,items:[{product_id:p.id,variant_id:variant.value,packaging_id:packaging.value,addon_ids:addons.value,quantity:quantity.value}]},'POST');if(v===selectionVersion)selectionQuote.value=q;}catch{}},250);});
let quoteVersion=0;let cartTimer:ReturnType<typeof setTimeout>;
function lineCut(index:number){const p=cartQuote.value?.applied_promotions?.length ? cartQuote.value.applied_promotions : cartQuote.value?.promotion?.allocations ? [cartQuote.value.promotion] : [];return p.reduce((sum:number,p:any)=>sum+(p.allocations??[]).filter((a:any)=>a.line_index===index).reduce((n:number,a:any)=>n+a.discount_minor,0),0);}
watch(()=>JSON.stringify([cart.value,voucherCode.value,rewardVoucher.value,customer.value?.id]),()=>{const v=++quoteVersion;cartQuote.value=undefined;cartQuoteError.value='';clearTimeout(cartTimer);cartQuotePending.value=!!cart.value.length;if(!cart.value.length)return;cartTimer=setTimeout(async()=>{try{const {customer_name,...body}=checkoutBody();const q=await customerApi('/api/v1/menu/'+route.params.token+'/quote',body,'POST');if(v===quoteVersion)cartQuote.value=q;}catch(e){if(v===quoteVersion)cartQuoteError.value=(e as Error).message;}finally{if(v===quoteVersion)cartQuotePending.value=false;}},300);});
</script>
<template>
    <main class="public-menu"><PlatformNotices customer/>
        <AiWaiter :hidden="menuDrawer || cartOpen || checkoutOpen || open" :token="String(route.params.token)" @choose="addRecommendation" @checkout="cartOpen=true" /><header class="public-menu-header"><Brand compact /><VBtn v-if="smAndDown" icon="ri-menu-line" variant="tonal" :aria-label="$ui('Buka menu pelanggan')" @click="menuDrawer=true"/><div v-else class="customer-toolbar"><CustomerReservations v-if="merchantId&&!lockedTable" ref="reservationRef" :token="String(route.params.token)" :signed-in="!!customer" @login="reservationLogin"/><VBtn v-if="customer" variant="text" size="small" prepend-icon="ri-history-line" @click="accountRef?.show('orders')">{{$ui('Riwayat pesanan')}}</VBtn><CustomerOrderHistory v-if="merchantId && !customer" :merchant="merchantId" :token="String(route.params.token)" /><CustomerAccount ref="accountRef" :token="String(route.params.token)" @changed="accountChanged" @wallet="wallet=$event" /><FullscreenToggle /><LanguageMenu /><ThemeToggle /></div></header><VNavigationDrawer v-if="smAndDown" v-model="menuDrawer" temporary location="end" :width="300" class="customer-menu-drawer"><div class="drawer-heading"><h2 class="text-h6">{{$ui('Menu pelanggan')}}</h2><VBtn icon="ri-close-line" variant="text" :aria-label="$ui('Tutup menu pelanggan')" @click="menuDrawer=false"/></div><VDivider/><div class="customer-drawer-actions" @click.capture="menuDrawer=false"><CustomerReservations v-if="merchantId&&!lockedTable" ref="reservationRef" :token="String(route.params.token)" :signed-in="!!customer" @login="reservationLogin"/><VBtn v-if="customer" variant="text" size="small" prepend-icon="ri-history-line" @click="accountRef?.show('orders')">{{$ui('Riwayat pesanan')}}</VBtn><CustomerOrderHistory v-if="merchantId && !customer" :merchant="merchantId" :token="String(route.params.token)" /><CustomerAccount ref="accountRef" :token="String(route.params.token)" @changed="accountChanged" @wallet="wallet=$event" /></div><VDivider class="mx-5"/><div class="drawer-tools"><FullscreenToggle/><LanguageMenu/><ThemeToggle/></div></VNavigationDrawer>
        <div class="page-heading"><div><p class="text-body-2 text-medium-emphasis mb-1">{{ t('Selamat datang', 'Welcome') }}</p><h1 class="text-h4">{{ branch || t('Menu pelanggan', 'Customer menu') }}</h1></div><VChip v-if="table" color="primary" variant="tonal" label>{{ table }}</VChip></div>
        <p class="text-body-1 text-medium-emphasis mb-6">{{ t('Pilih menu, lanjutkan pembayaran QRIS, dan pantau pesanan Anda.', 'Choose your items, pay with QRIS, and track your order.') }}</p>
        <VCard data-tour="catalog-browser" class="mb-6"><VCardText><VSelect v-if="!lockedTable" v-model="fulfillment" :label="$ui('Jenis pesanan')" :items="$uiOptions([{title:'Takeaway · Bawa pulang',value:'takeaway'},{title:'Dine-in · Makan di tempat',value:'dine_in'}])" class="mb-5"/><CatalogCategories v-model="category" v-model:subcategory="subcategory" :categories="categories" /><form class="public-menu-filters catalog-search" @submit.prevent="load()"><VTextField v-model="search" :label="t('Cari menu', 'Search menu')" prepend-inner-icon="ri-search-line" maxlength="100" clearable /></form></VCardText></VCard>
        <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert><VProgressLinear v-if="loading" indeterminate :aria-label="t('Memuat menu', 'Loading menu')" class="mb-6" />
        <VRow><VCol v-for="product in products" :key="product.id" cols="6" sm="6" lg="4"><MenuProductCard :product="product" :quantity="cart.filter(l=>l.product_id===product.id).reduce((sum,l)=>sum+l.quantity,0)" @choose="inspect(product)" @details="inspect(product)" /></VCol></VRow>
        <VCard v-if="!loading && !products.length && !error"><p class="list-empty" role="status">{{ t('Belum ada menu yang sesuai. Coba kategori atau kata pencarian lain.', 'No matching menu items. Try another category or search.') }}</p></VCard>
        <ListPagination :sizes="[12,24,36,48]" :page-size="pageSize" @update:page-size="pageSize = $event; load()" :model-value="page" :length="last" :disabled="loading" @update:model-value="load" />
        <VBtn v-if="!menuDrawer && !cartOpen && !checkoutOpen && !open" class="customer-cart-fab" rounded="pill" size="large" prepend-icon="ri-shopping-basket-2-line" :aria-label="t('Buka keranjang','Open cart')" @click="cartOpen=true"><span>{{t('Keranjang','Cart')}} · {{cart.reduce((n,l)=>n+l.quantity,0)}}</span><strong v-if="cart.length" class="ml-3">{{saleMoney(cartQuote?.total_minor??total)}}</strong></VBtn>
        <VDialog v-model="cartOpen" persistent content-class="customer-cart-panel" :max-width="500"><VCard class="customer-cart-card"><VCardTitle class="d-flex justify-space-between align-center"><h2 class="text-h5">{{$ui("Pesanan Anda")}}</h2><VBtn icon="ri-close-line" variant="text" :aria-label="$ui('Tutup keranjang')" @click="cartOpen=false"/></VCardTitle><VCardText>
            <div v-for="line in cart" :key="line.key" class="pos-cart-line"><div class="d-flex justify-space-between ga-3"><strong>{{ line.product_name }}</strong><VBtn icon="ri-close-line" variant="text" color="secondary" size="x-small" :aria-label="$ui(('Hapus ' + line.product_name))" :disabled="saving || review" @click="cart.splice(cart.indexOf(line), 1)" /></div><p v-if="line.description" class="text-body-2 mt-2 mb-3">{{ line.description }}</p><div class="d-flex align-center justify-space-between ga-3"><div class="d-flex align-center ga-3"><VBtn icon="ri-subtract-line" variant="tonal" color="secondary" size="x-small" :aria-label="$ui(('Kurangi ' + line.product_name))" :disabled="saving || review || line.quantity <= 1" @click="line.quantity--" /><span>{{ $number(line.quantity) }}</span><VBtn icon="ri-add-line" variant="tonal" color="secondary" size="x-small" :aria-label="$ui(('Tambah jumlah ' + line.product_name))" :disabled="saving || review || line.quantity >= 20" @click="line.quantity++" /></div><span><del v-if="lineCut(cart.indexOf(line))" class="text-caption text-medium-emphasis mr-2">{{saleMoney(line.unit_minor*line.quantity)}}</del>{{saleMoney(line.unit_minor*line.quantity-lineCut(cart.indexOf(line)))}}</span></div></div>
            <footer class="cart-summary"><div class="d-flex justify-space-between text-subtitle-1 my-6"><span>{{ taxRate ? $ui('Total termasuk pajak ') + taxRate / 100 + '%' : $ui('Total') }}</span><strong>{{cartQuotePending?$ui('Menghitung…'):saleMoney(cartQuote?.total_minor ?? total)}}</strong></div>
            <VAlert v-if="cartQuoteError" type="warning" variant="tonal" class="mb-4">{{cartQuoteError}}</VAlert><p v-if="cartQuote?.discount_minor" class="text-success mb-4">{{$ui("Hemat")}} {{saleMoney(cartQuote.discount_minor)}} · {{cartQuote.promotion?.name}}</p><p v-if="!cart.length" class="text-body-2 mb-5">{{$ui("Keranjang masih kosong. Tambahkan menu favorit Anda.")}}</p><VAlert v-if="orderError" type="error" variant="tonal" class="mb-6" role="alert">{{ orderError }}</VAlert>
            <VBtn block :disabled="!cart.length || !!cartQuoteError || cartQuotePending" @click="cartOpen=false;checkoutOpen=true;review=false">{{$ui("Periksa pesanan & checkout")}}</VBtn></footer>
        </VCardText></VCard></VDialog>
        <FormDialog v-model="checkoutOpen" :title="$ui('Checkout pesanan')" :width="860" :busy="saving"><VAlert v-if="!qrisAvailable && (review ? quoted?.total_minor : total) > 0" type="warning" variant="tonal" class="mb-6">{{$ui("QRIS toko belum tersedia. Hubungi kasir agar QRIS disiapkan sebelum melanjutkan pembayaran.")}}</VAlert><VSheet v-if="!review" border rounded class="pa-5 mb-6"><div v-for="line in cart" :key="line.key" class="d-flex justify-space-between ga-3 mb-3"><span>{{ line.product_name }} × {{ line.quantity }}</span><strong>{{ saleMoney(line.unit_minor*line.quantity) }}</strong></div><div class="d-flex justify-space-between ga-3 mt-5"><strong>{{$ui("Total sementara")}}</strong><strong>{{ saleMoney(cartQuote?.total_minor ?? total) }}</strong></div></VSheet><form v-if="!review" @submit.prevent="reviewOrder"><VRow><VCol cols="12" sm="6"><VSelect v-model="fulfillment" :label="$ui('Jenis pesanan')" :items="$uiOptions([{title:'Makan di tempat',value:'dine_in'},{title:'Bawa pulang',value:'takeaway'}])" :disabled="!!lockedTable || saving" /></VCol><VCol v-if="fulfillment === 'dine_in'" cols="12" sm="6"><VAutocomplete v-model="tableId" :label="$ui('Pilih meja')" :items="$uiOptions(tables)" item-title="name" item-value="id" :disabled="!!lockedTable || saving" required /></VCol><VCol cols="12"><VTextField v-model="customerName" :label="$ui('Nama pemesan')" maxlength="80" :readonly="!!customer" required :disabled="saving" /></VCol><VCol cols="12" v-if="!voucherCode && !rewardVoucher"><VAlert v-if="cartQuote?.discount_minor" variant="tonal" color="success" icon="ri-price-tag-3-line"><strong>{{$ui("Diskon aktif · −")}}{{saleMoney(cartQuote.discount_minor)}}</strong><div v-for="(promotion,index) in cartQuote.applied_promotions" :key="index" class="text-body-2 mt-1">{{promotion.name}}</div></VAlert><p v-else class="text-body-2 text-medium-emphasis mb-0">{{$ui("Diskon yang memenuhi syarat akan diterapkan otomatis.")}}</p></VCol><VCol v-if="customer" cols="12"><VoucherPicker v-model:code="voucherCode" v-model:voucher="rewardVoucher" :vouchers="wallet?.vouchers" :disabled="saving" /></VCol><VCol cols="12"><VTextarea v-model="notes" :label="$ui('Catatan (opsional)')" maxlength="500" rows="2" :disabled="saving" /></VCol></VRow><p v-if="!customer" class="text-body-2 text-medium-emphasis mt-5">{{$ui("Masuk atau daftar untuk menggunakan voucher dan memperoleh poin. Anda tetap dapat memesan sebagai tamu.")}}</p><div class="d-flex justify-end mt-6"><VBtn type="submit" :loading="saving">{{$ui("Periksa rincian pesanan")}}</VBtn></div></form>
            <section v-else-if="quoted" class="mt-6"><VSheet v-if="automaticTotal!==null" border rounded class="pa-4 mb-5"><p class="text-body-2">{{$ui("Dengan diskon otomatis:")}} {{saleMoney(automaticTotal)}} {{$ui("· Dengan voucher:")}} {{saleMoney(quoted.total_minor)}}</p><VBtn size="small" variant="tonal" :disabled="saving" @click="voucherCode='';rewardVoucher=null;reviewOrder()">{{$ui("Gunakan diskon otomatis")}}</VBtn></VSheet><h3 class="text-h6 mb-5">{{$ui("Periksa rincian sebelum pembayaran")}}</h3><VSheet v-for="(line,index) in quoted.lines" :key="index" border rounded class="pa-4 mb-4"><div class="d-flex justify-space-between ga-3"><strong>{{ line.product_name }} × {{ line.quantity }} <VChip v-if="line.is_gift" size="small" color="success">{{$ui('Gratis')}}</VChip></strong><span class="text-no-wrap">{{ saleMoney(line.is_gift?0:line.total_minor) }}</span></div><p v-if="line.variant_name" class="text-body-2 mt-2 mb-0">{{$ui("Varian:")}} {{ line.variant_name }}</p><p v-if="line.packaging_name" class="text-body-2 mt-2 mb-0">{{$ui("Kemasan:")}} {{ line.packaging_name }}</p><p v-for="addon in JSON.parse(line.addons)" :key="addon.id" class="text-body-2 mt-2 mb-0">+ {{ addon.name }} · {{ saleMoney(line.is_gift?0:addon.price_minor) }}</p><p class="text-caption text-medium-emphasis mt-2 mb-0">{{ saleMoney(line.is_gift?0:line.unit_minor) }} {{$ui("per porsi")}}</p></VSheet><p class="mt-5">{{$ui("Jenis pesanan:")}} {{fulfillment==='dine_in'?$ui('Makan di tempat'):$ui('Bawa pulang')}} {{tables.find(t=>t.id===tableId)?.name??''}}</p><PaymentSummary v-if="quoted" :subtotal="quoted.subtotal_minor" :discount="quoted.discount_minor" :tax="quoted.tax_minor" :total="quoted.total_minor" :promotion="quoted.promotion?.name"/><p v-if="notes" class="text-body-2 mb-5">{{$ui("Catatan:")}} {{ notes }}</p><VAlert variant="tonal" color="info" class="mb-6">{{$ui("Setelah checkout, bayar QRIS atau bagi tagihan. Pesanan diproses setelah bukti seluruh pembayaran diverifikasi kasir.")}}</VAlert><div class="checkout-review-actions"><VBtn variant="tonal" color="secondary" :disabled="saving" @click="review=false">{{$ui("Ubah pesanan")}}</VBtn><VBtn :loading="saving" :disabled="!qrisAvailable && quoted.total_minor > 0" @click="submitOrder">{{$ui("Lanjut pembayaran")}}</VBtn></div></section>
        </FormDialog>
<footer class="text-body-2 text-medium-emphasis mt-10">© {{new Date().getFullYear()}} {{$ui("rejify")}}</footer>
        <FormDialog v-model="open" :title="selected?.name ?? t('Pilihan menu', 'Menu options')"><template v-if="selected"><VAlert v-if="selectionError" type="error" variant="tonal" class="mb-6" role="alert">{{ selectionError }}</VAlert><ProductGallery :url="selected.gallery_url" :variant="variant" :name="selected.name"/><p v-if="selected.description" class="mb-6">{{ selected.description }}</p><VSelect v-if="selected.variants.length" v-model="variant" :label="t('Varian', 'Variant')" :items="$uiOptions([...(!selected.has_variants ? [{ title: t('Produk dasar', 'Base item') + ' · ' + saleMoney(selected.price_minor), value: null }] : []), ...selected.variants.map(item => ({ title: item.name + ' · ' + saleMoney(item.price_minor), value: item.id }))])" class="mb-6" /><div v-for="group in selected.groups" :key="group.id" class="mb-5"><h3 class="text-subtitle-1">{{$catalog(group.name)}}</h3><p class="text-body-2 text-medium-emphasis">{{ t('Pilihan saat pemesanan', 'Choices when ordering') }}: {{ $number(group.min_selections) }}–{{ $number(group.max_selections) }}</p><VCheckbox v-for="option in group.options" :key="option.id" v-model="addons" :disabled="!addons.includes(option.id) && group.options.filter(o => addons.includes(o.id)).length >= group.max_selections" :value="option.id" :label="$ui((option.name + (option.unit ? ' / ' + option.unit : '') + ' · +' + saleMoney(option.price_minor)))" /></div><VDivider class="my-5" /><div class="d-flex justify-space-between text-subtitle-1 mb-4"><span>{{ t('Total pilihan sebelum pajak', 'Selection total before tax') }}</span><strong><del v-if="selectionQuote?.discount_minor" class="text-medium-emphasis text-caption mr-2">{{saleMoney(price*quantity)}}</del>{{saleMoney(selectionQuote ? selectionQuote.subtotal_minor-selectionQuote.discount_minor : price*quantity)}}</strong></div><PromotionSummary :promotion="selectionQuote?.promotion" :offers="selectionQuote?.available_promotions"/><form @submit.prevent="add"><NumberInput :precision="0" v-model.number="quantity"  :label="$ui('Jumlah')" min="1" max="20" step="1" required class="mb-6" /><div class="dialog-actions"><VBtn type="submit" variant="tonal">{{ t('Tambah ke pesanan', 'Add to order') }}</VBtn><VBtn variant="text" color="secondary" @click="open = false">{{ t('Tutup', 'Close') }}</VBtn></div></form></template></FormDialog>
    </main>
</template>

<style scoped>
.drawer-heading{display:flex;align-items:center;justify-content:space-between;padding:16px 20px}.customer-drawer-actions{display:flex;flex-direction:column;gap:16px;padding:24px 20px}.customer-drawer-actions :deep(.v-btn){width:100%;justify-content:flex-start;height:44px}.drawer-tools{display:flex;justify-content:center;gap:16px;padding:24px 20px}.customer-toolbar{display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap}.customer-toolbar :deep(.v-btn){height:36px;border-radius:8px}@media(max-width:599px){.public-menu-header{flex-wrap:wrap}.customer-toolbar{width:100%;justify-content:flex-start;gap:6px}.customer-toolbar :deep(.v-btn){padding-inline:10px;font-size:12px}}
.customer-cart-fab{position:fixed;z-index:1005;left:50%;transform:translateX(-50%);bottom:calc(22px + env(safe-area-inset-bottom));box-shadow:0 8px 28px rgba(0,0,0,.2)!important}.customer-cart-card{height:100%;display:flex;flex-direction:column}.customer-cart-card :deep(.v-card-text){overflow:auto;display:flex;flex-direction:column;flex:1;min-height:0}.cart-summary{margin-top:auto;padding-top:16px}.public-menu{padding-bottom:110px!important}:global(.customer-cart-panel){position:fixed!important;right:0!important;top:0!important;bottom:0!important;margin:0!important;max-height:100dvh!important;height:100dvh!important;border-radius:0!important}@media(max-width:599px){:global(.customer-cart-panel){top:auto!important;width:100%!important;max-width:100%!important;height:85dvh!important;border-radius:20px 20px 0 0!important}.customer-cart-fab{bottom:calc(14px + env(safe-area-inset-bottom));max-width:calc(100vw - 100px);font-size:12px}}.catalog-search { grid-template-columns: minmax(0,1fr); }</style>

<style scoped>.checkout-review-actions{display:flex;justify-content:flex-end;gap:12px}@media(max-width:599px){.checkout-review-actions{display:grid;grid-template-columns:minmax(0,.8fr) minmax(0,1.2fr);gap:8px}.checkout-review-actions .v-btn{min-width:0;padding-inline:8px;font-size:12px;letter-spacing:0}}</style>
