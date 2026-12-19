<script setup lang="ts">
import { apiFetch } from './http';

import {useRoute} from 'vue-router';
const reservationRoute=useRoute();
const reservationPreset=ref<any>();
import EmptyState from './EmptyState.vue';
import GiftSummary from './GiftSummary.vue';
import PaymentSummary from './PaymentSummary.vue';
import PromotionSummary from './PromotionSummary.vue';
import {confirmAction} from './alerts';
import ProductGallery from "./ProductGallery.vue";
import MenuProductCard from "./MenuProductCard.vue";
import SplitBill from './SplitBill.vue';
import { useLiveFilters } from './useLiveFilters';
import LoyaltyWallet from './LoyaltyWallet.vue';
import CatalogCategories from './CatalogCategories.vue';
import LoyaltyCustomer from './LoyaltyCustomer.vue';
import ListPagination from './ListPagination.vue';
import { computed, ref, watch } from 'vue';
import { useMerchantContext } from './merchantContext';
import FormDialog from './materialize/FormDialog.vue';
import { SaleError, saleMethods, saleMoney, saleRequest, saleRequestKey, saleStatus, type SaleOrder, type SaleProduct } from './salesApi';

const fulfillment=ref('takeaway');
const pageSize = ref(12);

type CartLine = { packaging_name?:string|null; key: string; product: SaleProduct; variant_id: number | null; packaging_id: number | null; addon_ids: number[]; quantity: number; unit_minor: number };
const context = useMerchantContext();
const merchant = computed(() => context.context?.active_merchant_id);
const products = ref<SaleProduct[]>([]);
const categories = ref<{ id: number; name: string; parent_id: number | null }[]>([]);
const currentShift = ref<{ id: number; name: string } | null>(null);
const canCheckout = ref(false);
const search = ref('');
const category = ref<number | null>(null), subcategory = ref<number | null>(null), taxRate = ref(0);
const tax = computed(() => Math.floor((Math.max(0, subtotal.value - discount.value) * taxRate.value + 5000) / 10000));
const page = ref(1);
const lastPage = ref(1);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const cart = ref<CartLine[]>([]);
const cartElement = ref<HTMLElement>();
const subtotal = computed(() => cart.value.reduce((sum, line) => sum + line.unit_minor * line.quantity, 0) + (checkoutOpen.value ? (promotionQuote.value?.lines??[]).filter((l:any)=>l.is_gift).reduce((sum:number,l:any)=>sum+l.total_minor,0):0));
const promotionQuote=ref<any>();
const discount = ref(0);
const total = computed(() => Math.max(0, subtotal.value - discount.value) + tax.value);
const discountId = ref<number | null>(null);
const voucherCode = ref('');
const rewardVoucherId = ref<number | null>(null);
const promotionKey = computed(() => JSON.stringify([discountId.value, voucherCode.value.trim().toUpperCase(), rewardVoucherId.value, payment.value.customer_id]));
const appliedPromotionKey = ref(JSON.stringify([null, '', null, null]));
const promotionDirty = computed(() => promotionKey.value !== appliedPromotionKey.value);
const count = computed(() => cart.value.reduce((sum, line) => sum + line.quantity, 0));
const configuring = ref<SaleProduct>();
const configurationOpen = ref(false);
const configuration = ref({ packaging_id: null as number | null, variant_id: null as number | null, addon_ids: [] as number[], quantity: 1 });
const configurationError = ref('');
const checkoutOpen = ref(false), rewardsOpen = ref(false);
watch(checkoutOpen, open => { if (!open){discount.value = 0;promotionQuote.value=undefined;} });
const checkoutError = ref('');
const receiptOpen = ref(false), splitRequested = ref(false);
const receipt = ref<SaleOrder>();
const lookupQuery = ref('');
const lookupLoading = ref(false);
const lookups = ref<{ loyalty_enabled?: boolean; branch?: { name: string; logo_url: string | null }; customers: { id: number; name: string; phone: string | null }[]; tables: { id: number; name: string }[]; discounts: { id: number; name: string }[] }>({ customers: [], tables: [], discounts: [] });
const payment = ref({
    method: 'cash', paid: true, received_amount: '', confirmed: false,
    customer_id: null as number | null, table_id: null as number | null, notes: '',
});
const paymentAllowed = computed(() => !payment.value.paid || payment.value.method === 'cash' || payment.value.confirmed);
let loadVersion = 0;
let previousPayload = '';
let requestId = '';
async function load(target = 1) {
    const version = ++loadVersion;
    if (!merchant.value) return;
    loading.value = true;
    error.value = '';
    try {
        const params = new URLSearchParams({ per_page: String(pageSize.value), page: String(target), fulfillment:fulfillment.value, q: search.value ?? '' });
        if (subcategory.value !== null) params.set('subcategory_id', String(subcategory.value));
        if (category.value !== null) params.set('category_id', String(category.value));
        const data = await saleRequest(merchant.value, 'catalog?' + params);
        if (version !== loadVersion) return;
        products.value = data.products.data;
        page.value = data.products.current_page;
        lastPage.value = data.products.last_page;
        categories.value = data.categories; taxRate.value = data.tax.tax_rate_bps;
        currentShift.value = data.current_shift;
        canCheckout.value = data.can_checkout;
    } catch (failure) {
        if (version === loadVersion) error.value = (failure as Error).message;
    } finally {
        if (version === loadVersion) loading.value = false;
    }
}
watch([merchant], () => void load(), { immediate: true });
watch(merchant, () => {
    cart.value = [];
    checkoutOpen.value = configurationOpen.value = receiptOpen.value = false;
});
function inspectProduct(product:SaleProduct){configuring.value=product;configuration.value={packaging_id:null,variant_id:null,addon_ids:[],quantity:1};configurationError.value='';configurationOpen.value=true;}
function choose(product: SaleProduct) {
    if (product.variants.length || product.groups.length || product.packaging?.length) {
        configuring.value = product;
        configuration.value = { packaging_id: null, variant_id: null, addon_ids: [], quantity: 1 };
        configurationError.value = '';
        configurationOpen.value = true;
    } else {
        add(product);
    }
}
function packagingFor(product: SaleProduct, variant: number | null) { return product.variants.find(item => item.id === variant)?.packaging ?? product.packaging ?? []; }
function configuredPrice(product: SaleProduct, variant: number | null, addonIds: number[], packaging: number | null = null) {
    let price = product.variants.find(item => item.id === variant)?.price_minor ?? product.price_minor;
    const pack = packagingFor(product, variant)[0];
    price = (pack?.price_minor ?? price) + (pack?.extra_price_minor ?? 0);
    for (const group of product.groups) {
        for (const option of group.options) if (addonIds.includes(option.id)) price += option.price_minor;
    }
    return price;
}
function add(product: SaleProduct, variant: number | null = null, addonIds: number[] = [], quantity = 1, packaging: number | null = null) {
    const ids = [...addonIds].sort((a, b) => a - b);
    if(product.packaging_ready===false){error.value=product.unavailable_reason??'Perlu pengaturan kemasan';return;}
    packaging=packagingFor(product,variant)[0]?.id??null;
    const key = JSON.stringify([product.id, variant, ids, packaging]);
    const existing = cart.value.find(line => line.key === key);
    if ((existing?.quantity ?? 0) + quantity > 999 || (!existing && cart.value.length >= 50)) {
        configurationError.value = error.value = 'Keranjang mencapai batas jumlah item.';
        return;
    }
    if (existing) existing.quantity += quantity;
    else cart.value.push({ key, product, variant_id: variant, packaging_id: packaging, addon_ids: ids, quantity, unit_minor: configuredPrice(product, variant, ids, packaging) });
    configurationOpen.value = false;
}
function addConfigured() {
    if (!configuring.value) return;
    if (configuring.value.has_variants && !configuration.value.variant_id) { configurationError.value = 'Pilih varian aktif.'; return; }
    for (const group of configuring.value.groups) {
        const selected = group.options.filter(option => configuration.value.addon_ids.includes(option.id)).length;
        if (selected < group.min_selections || selected > group.max_selections) {
            configurationError.value = 'Pilih ' + group.min_selections + '–' + group.max_selections + ' opsi untuk ' + group.name + '.';
            return;
        }
    }
    add(configuring.value, configuration.value.variant_id, configuration.value.addon_ids, Number(configuration.value.quantity), configuration.value.packaging_id);
}
function lineDescription(line: CartLine) {
    const names = line.product.groups.flatMap(group => group.options)
        .filter(option => line.addon_ids.includes(option.id)).map(option => option.name);
    const variant = line.product.variants.find(item => item.id === line.variant_id);
    return [variant?.name, line.packaging_name ?? packagingFor(line.product, line.variant_id).find(item => item.id === line.packaging_id)?.name, ...names].filter(Boolean).join(' · ');
}
async function loadLookups() {
    if (!merchant.value) return;
    lookupLoading.value = true;
    try {
        if(reservationRoute.query.reservation_id&&!reservationPreset.value){const r=await apiFetch('/api/v1/reservations/'+merchant.value+'/'+reservationRoute.query.reservation_id,{headers:{Accept:'application/json'}});if(r.ok){const d=await r.json();if(d.reservation.status==='arrived'){reservationPreset.value=d.reservation;fulfillment.value='dine_in';payment.value.table_id=d.reservation.table_id;payment.value.customer_id=d.reservation.customer_id;}}}
        lookups.value = await saleRequest(merchant.value, 'lookups?' + new URLSearchParams({ per_page: String(pageSize.value), search: lookupQuery.value }));
    } catch (failure) {
        checkoutError.value = (failure as Error).message;
    } finally {
        lookupLoading.value = false;
    }
}
function openCheckout() {
    splitRequested.value = false;
    rewardsOpen.value = false; rewardVoucherId.value = null; discountId.value = null; voucherCode.value = ''; discount.value = 0;
    payment.value = { method: 'cash', paid: true, received_amount: '', confirmed: false, customer_id: null, table_id: null, notes: '' };
    if(reservationPreset.value){payment.value.table_id=reservationPreset.value.table_id;payment.value.customer_id=reservationPreset.value.customer_id;fulfillment.value='dine_in';}
    appliedPromotionKey.value = promotionKey.value;
    checkoutError.value = '';
    previousPayload = '';
    lookupQuery.value = '';
    checkoutOpen.value = true;
    void loadLookups(); void applyPromotion();
}
function saleItems() {
    return cart.value.map(line => ({ product_id: line.product.id, variant_id: line.variant_id, packaging_id: line.packaging_id, quantity: line.quantity, addon_ids: line.addon_ids }));
}
async function useReward(id: number) { rewardsOpen.value = false; rewardVoucherId.value = id; discountId.value = null; voucherCode.value = ''; await applyPromotion(); }
watch(() => payment.value.customer_id, () => { rewardVoucherId.value = null; appliedPromotionKey.value = ''; if(checkoutOpen.value) void applyPromotion(); });
async function applyPromotion() {
    if (!merchant.value || saving.value) return;
    if((voucherCode.value.trim()||rewardVoucherId.value) && promotionQuote.value?.discount_minor>0 && promotionDirty.value && !await confirmAction('Gunakan voucher?','Voucher menggantikan seluruh diskon otomatis. Potongan tidak digabung.','Gunakan voucher'))return;
    saving.value = true; checkoutError.value = '';
    try {
        const quote = await saleRequest(merchant.value, 'quote', 'POST', { fulfillment:fulfillment.value, items: saleItems(), discount_id: discountId.value, voucher_code: voucherCode.value.trim().toUpperCase() || null, reward_voucher_id: rewardVoucherId.value, customer_id: payment.value.customer_id });
        quote.lines.filter((l:any)=>!l.is_gift).forEach((line: any, index: number) => { cart.value[index].unit_minor=line.unit_minor;cart.value[index].packaging_id=line.packaging_item_id;cart.value[index].packaging_name=line.packaging_name; });
        promotionQuote.value=quote; discount.value = quote.discount_minor; taxRate.value = quote.tax_rate_bps;
        appliedPromotionKey.value = promotionKey.value;
        payment.value.confirmed = false;
    } catch (failure) { checkoutError.value = (failure as Error).message; }
    finally { saving.value = false; }
}
async function checkout() {
    if (!merchant.value || saving.value || !paymentAllowed.value || promotionDirty.value) return;
    const body = {
        fulfillment:fulfillment.value, reward_voucher_id: rewardVoucherId.value, items: saleItems(), discount_id: discountId.value, voucher_code: voucherCode.value.trim().toUpperCase() || null,
        method: payment.value.method, paid: payment.value.paid, expected_total_minor: total.value, expected_gift_signature:promotionQuote.value?.gift_signature??null,
        received_amount: payment.value.method === 'cash' && payment.value.paid ? payment.value.received_amount.trim().replace(',', '.') : null,
        customer_id: payment.value.customer_id, table_id: payment.value.table_id, notes: payment.value.notes || null,
    };
    const fingerprint = JSON.stringify(body);
    if (fingerprint !== previousPayload) {
        requestId = saleRequestKey();
        previousPayload = fingerprint;
    }
    saving.value = true;
    checkoutError.value = '';
    try {
        receipt.value = await saleRequest(merchant.value, 'checkout', 'POST', { ...body, request_id: requestId });
        cart.value = [];
        discount.value = 0;
        checkoutOpen.value = false;
        receiptOpen.value = true;
        await load(page.value);
    } catch (failure) {
        if (failure instanceof SaleError && failure.detail.code === 'sale_price_changed') appliedPromotionKey.value='';
        if (failure instanceof SaleError && failure.detail.code === 'sale_price_changed' && failure.detail.lines?.length === cart.value.length) {
            failure.detail.lines.forEach((line, index) => { cart.value[index].unit_minor = line.unit_minor; });
            discount.value = failure.detail.discount_minor ?? 0; taxRate.value = failure.detail.tax_rate_bps ?? taxRate.value;
            payment.value.confirmed = false;
        }
        checkoutError.value = (failure as Error).message;
    } finally {
        saving.value = false;
    }
}

watch(fulfillment,async()=>{configurationOpen.value=false;await load();if(cart.value.length){await applyPromotion();checkoutError.value='Jenis pesanan berubah. Periksa kemasan dan total terbaru sebelum membayar.';}});
useLiveFilters([search, category, subcategory], () => load());
useLiveFilters([lookupQuery], () => loadLookups());
</script>

<template>
    <div class="page-heading">
        <h1 class="text-h5 font-weight-medium">{{$ui("Kasir")}}</h1>
        <div class="d-flex align-center flex-wrap ga-3"><VChip v-if="currentShift" color="success" size="small" label>{{ currentShift.name }}</VChip><VBtn to="/shifts" variant="tonal" prepend-icon="ri-time-line">{{$ui("Shift kasir")}}</VBtn><VBtn to="/orders" variant="tonal" color="secondary">{{$ui("Pesanan")}}</VBtn></div>
    </div>
    <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
    <VAlert v-if="!loading && !currentShift" type="info" variant="tonal" class="mb-6">{{$ui("Buka shift kasir untuk melakukan checkout.")}}</VAlert>
    <VAlert v-if="!loading && !canCheckout && merchant" type="warning" variant="tonal" class="mb-6">{{$ui("Langganan belum aktif untuk checkout.")}}</VAlert>
    <VRow class="pos-layout">
        <VCol cols="12" lg="8">
            <VCard class="mb-6" data-tour="pos-catalog">
                <VCardText>
                    <VSelect v-model="fulfillment" :label="$ui('Jenis pesanan')" :items="$uiOptions([{title:'Takeaway · Bawa pulang',value:'takeaway'},{title:'Dine-in · Makan di tempat',value:'dine_in'}])" class="mb-5"/><CatalogCategories v-model="category" v-model:subcategory="subcategory" :categories="categories" /><form class="pos-filters" role="search" @submit.prevent="load()">
                        <VTextField v-model="search" :label="$ui('Cari nama, SKU, atau barcode')" prepend-inner-icon="ri-search-line" maxlength="150" clearable @click:clear="search = ''; load()" />

                        
                    </form>
                </VCardText>
            </VCard>
            <VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memuat katalog')" class="mb-4" />
            <VRow>
                <VCol v-for="product in products" :key="product.id" cols="6" sm="6" xl="4">
                    <MenuProductCard :product="product" compact :disabled="saving || !canCheckout || product.stock_units===0" @choose="choose(product)" @details="inspectProduct(product)" />
                </VCol>
            </VRow>
            <VCard v-if="!loading && !products.length"><EmptyState title="Tidak ada produk ditemukan" description="Coba kata pencarian atau kategori lain." icon="ri-search-line"/></VCard>
            <ListPagination :sizes="[12,24,36,48]" :page-size="pageSize" @update:page-size="pageSize = $event; load()" :model-value="page" :length="lastPage" :disabled="loading" @update:model-value="load" />
        </VCol>
        <VCol cols="12" lg="4">
            <div ref="cartElement">
                <VCard data-tour="pos-cart">
                    <VCardTitle class="d-flex align-center justify-space-between">{{$ui("Keranjang")}} <VChip size="small" color="primary" label>{{ count }} {{$ui("item")}}</VChip></VCardTitle>
                    <VCardText>
                        <p v-if="!cart.length" class="text-body-1 text-medium-emphasis mb-0">{{$ui("Pilih produk untuk membuat pesanan.")}}</p>
                        <div v-for="line in cart" :key="line.key" class="pos-cart-line">
                            <div class="d-flex justify-space-between ga-3 mb-1"><span class="font-weight-medium">{{ line.product.name }}</span><VBtn icon="ri-close-line" variant="text" color="secondary" size="x-small" :aria-label="$ui(('Hapus ' + line.product.name))" :disabled="saving" @click="cart.splice(cart.indexOf(line), 1)" /></div>
                            <p v-if="lineDescription(line)" class="text-body-2 text-medium-emphasis mb-3">{{ lineDescription(line) }}</p>
                            <div class="d-flex align-center justify-space-between ga-3">
                                <div class="d-flex align-center ga-2"><VBtn icon="ri-subtract-line" variant="tonal" color="secondary" size="x-small" :aria-label="$ui(('Kurangi ' + line.product.name))" :disabled="saving || line.quantity <= 1" @click="line.quantity--" /><span>{{ $number(line.quantity) }}</span><VBtn icon="ri-add-line" variant="tonal" color="secondary" size="x-small" :aria-label="$ui(('Tambah jumlah ' + line.product.name))" :disabled="saving || line.quantity >= 999" @click="line.quantity++" /></div>
                                <span class="text-body-2">{{ saleMoney(line.unit_minor * line.quantity) }}</span>
                            </div>
                        </div>
                        <VDivider class="my-5" />
                        <div class="d-flex justify-space-between text-subtitle-1 mb-5"><span>{{$ui("Total (termasuk pajak")}} {{ taxRate / 100 }}%)</span><span>{{ saleMoney(total) }}</span></div>
                        <VBtn block :disabled="!cart.length || !currentShift || !canCheckout || saving" @click="openCheckout">{{$ui("Checkout")}}</VBtn>
                    </VCardText>
                </VCard>
            </div>
        </VCol>
    </VRow>
    <VBtn v-if="cart.length" class="pos-mobile-cart d-lg-none" @click="cartElement?.scrollIntoView({ behavior: 'smooth', block: 'start' })">{{$ui("Keranjang ·")}} {{ count }} {{$ui("item ·")}} {{ saleMoney(total) }}</VBtn>
    <FormDialog v-model="configurationOpen" :title="$ui((configuring?.name ?? 'Pilihan produk'))" :width="600">
        <form v-if="configuring" @submit.prevent="addConfigured"><ProductGallery :url="configuring.gallery_url" :variant="configuration.variant_id" :name="configuring.name"/>
            <VAlert v-if="configurationError" type="error" variant="tonal" class="mb-6" role="alert">{{ configurationError }}</VAlert>
            <VSelect v-if="configuring.variants.length" v-model="configuration.variant_id" :label="$ui('Varian')" @update:model-value="configuration.packaging_id = null" :items="$uiOptions([...(!configuring.has_variants ? [{ title: 'Produk dasar · ' + saleMoney(configuring.price_minor), value: null }] : []), ...configuring.variants.map(item => ({ title: item.name + ' · ' + saleMoney(item.price_minor), value: item.id }))])" class="mb-6" />
            <div v-for="group in configuring.groups" :key="group.id" class="mb-5">
                <h3 class="text-subtitle-1">{{$catalog(group.name)}}</h3><p class="text-body-2 text-medium-emphasis mb-2">{{$ui("Pilih")}} {{ $number(group.min_selections) }}–{{ $number(group.max_selections) }} {{$ui("opsi")}}</p>
                <VCheckbox v-for="option in group.options" :key="option.id" v-model="configuration.addon_ids" :disabled="!configuration.addon_ids.includes(option.id) && group.options.filter(o => configuration.addon_ids.includes(o.id)).length >= group.max_selections" :value="option.id" :label="$ui((option.name + (option.unit ? ' / ' + option.unit : '') + ' · +' + saleMoney(option.price_minor)))" />
            </div>
<NumberInput :precision="0" v-model.number="configuration.quantity"  :label="$ui('Jumlah')" min="1" max="999" step="1" required class="mb-6" />
            <div class="d-flex justify-space-between mb-5"><span>{{$ui("Harga per item")}}</span><strong>{{ saleMoney(configuredPrice(configuring, configuration.variant_id, configuration.addon_ids, configuration.packaging_id)) }}</strong></div>
            <div class="dialog-actions"><VBtn type="submit">{{$ui("Tambahkan ke keranjang")}}</VBtn><VBtn variant="tonal" color="secondary" @click="configurationOpen = false">{{$ui("Batal")}}</VBtn></div>
        </form>
    </FormDialog>
    <FormDialog v-model="checkoutOpen" :title="$ui('Checkout')" :busy="saving" :width="960">
        <template v-if="lookups.loyalty_enabled && rewardsOpen && merchant && payment.customer_id"><VBtn variant="text" prepend-icon="ri-arrow-left-line" class="mb-5" @click="rewardsOpen = false">{{$ui("Kembali ke pembayaran")}}</VBtn><LoyaltyWallet :merchant="merchant" :customer="payment.customer_id" pos @use="useReward" /></template><form v-else @submit.prevent="checkout" class="checkout-form"><div class="checkout-grid"><section :aria-label="$ui('Ringkasan transaksi')"><GiftSummary :lines="promotionQuote?.lines??[]"/><PromotionSummary :promotion="promotionQuote?.promotion"/><PaymentSummary :subtotal="subtotal" :discount="discount" :tax="tax" :total="total" :promotion="promotionQuote?.promotion?.name"/>
            <VAlert v-if="checkoutError" type="error" variant="tonal" class="mb-6" role="alert">{{ checkoutError }}</VAlert>
<VSheet border rounded class="pa-4 mb-5"><h3 class="text-subtitle-1 mb-4">{{$ui("Ringkasan pesanan")}}</h3><div v-for="line in cart" :key="line.key" class="d-flex justify-space-between ga-3 mb-3 text-body-2"><span>{{ line.product.name }} × {{ line.quantity }}<small v-if="lineDescription(line)" class="d-block text-medium-emphasis">{{ lineDescription(line) }}</small></span><span class="text-no-wrap">{{ saleMoney(line.unit_minor * line.quantity) }}</span></div></VSheet>                <LoyaltyCustomer v-if="merchant" v-model="payment.customer_id" :merchant="merchant" :disabled="saving" @use="useReward" @rewards="rewardsOpen = true" /></section><section :aria-label="$ui('Pembayaran')"><h3 class="text-h6 mb-6">{{$ui("Pembayaran")}}</h3><VRow>
                <VCol cols="12" sm="6"><VTextField v-model="voucherCode" :label="$ui('Kode voucher (opsional)')" maxlength="50" :disabled="saving || discountId !== null || !!rewardVoucherId" /></VCol>
                <VCol cols="12"><PromotionSummary :offers="promotionQuote?.available_promotions" :applied="promotionQuote?.applied_promotions"/><VBtn variant="tonal" :loading="saving" @click="applyPromotion">{{$ui("Terapkan promosi")}}</VBtn><span v-if="promotionDirty" class="text-body-2 ml-3">{{$ui("Terapkan untuk memeriksa total terbaru.")}}</span></VCol>
                <VCol cols="12" sm="6"><VSelect v-model="payment.method" :label="$ui('Metode pembayaran')" :items="$uiOptions(saleMethods)" :disabled="saving" @update:model-value="payment.confirmed = false" /></VCol>
                <VCol cols="12"><VBtn variant="tonal" size="small" prepend-icon="ri-scissors-line" :disabled="saving" @click="payment.paid=false; splitRequested=true">{{$ui("Bagi tagihan setelah membuat pesanan")}}</VBtn><p v-if="!payment.paid" class="text-body-2 text-medium-emphasis mt-3 mb-0">{{$ui("Buat pesanan, kemudian tentukan bagian nominal atau item dan terima pembayaran masing-masing.")}}</p></VCol><VCol cols="12" sm="6"><TitleSwitch v-model="payment.paid" :title="$ui('Lunas')" :disabled="saving" /></VCol>
                <VCol v-if="payment.paid && payment.method === 'cash' && total > 0" cols="12"><NumberInput :precision="2" v-model="payment.received_amount" :label="$ui('Uang diterima')" prefix="Rp"  required :disabled="saving" /></VCol>
                <VCol v-if="payment.paid && payment.method !== 'cash'" cols="12"><VCheckbox v-model="payment.confirmed" :label="$ui('Pembayaran sudah diterima dan diverifikasi')" :disabled="saving" /></VCol>


                <VCol v-if="rewardVoucherId" cols="12"><VChip closable color="primary" variant="tonal" @click:close="rewardVoucherId = null; discount = 0; appliedPromotionKey = promotionKey">{{$ui("Voucher hadiah dipilih")}}</VChip></VCol>
                <VCol cols="12"><VAutocomplete v-model:search="lookupQuery" v-model="payment.table_id" :label="$ui('Meja (opsional)')" :items="$uiOptions(lookups.tables)" item-title="name" item-value="id" clearable :disabled="saving" /></VCol>
                <VCol cols="12"><VTextarea v-model="payment.notes" :label="$ui('Catatan pesanan (opsional)')" maxlength="2000" rows="2" :disabled="saving" /></VCol>

            </VRow></section></div><div class="dialog-actions checkout-actions"><VBtn type="submit" :loading="saving" :disabled="!paymentAllowed || promotionDirty">{{ payment.paid ? $ui('Simpan pembayaran') : $ui('Buat pesanan') }}</VBtn><VBtn variant="tonal" color="secondary" :disabled="saving" @click="checkoutOpen = false">{{$ui("Batal")}}</VBtn></div>
        </form>
    </FormDialog>
    <FormDialog v-model="receiptOpen" :title="$ui(('Pesanan #' + (receipt?.id ?? '')))">
        <template v-if="receipt"><VSheet v-if="receipt.customer_name" border rounded class="pa-4 mb-4"><strong>{{ receipt.customer_name }}</strong><p class="text-body-2 mb-1">{{ receipt.customer_phone }}</p><p v-if="lookups.loyalty_enabled" class="text-body-2 mb-0">+{{ $number(receipt.points_earned ?? 0) }} {{$ui("poin · Poin terkini")}} {{ $number(receipt.points_balance ?? 0) }}</p></VSheet><div v-if="lookups.branch" class="text-center mb-5"><VImg v-if="lookups.branch.logo_url" :src="lookups.branch.logo_url" height="72" max-width="180" contain class="mx-auto mb-3" alt="Logo toko" /><h3 class="text-h6">{{ lookups.branch.name }}</h3></div>
            <VChip :color="receipt.payment_status === 'paid' ? 'success' : 'warning'" label class="mb-6">{{$ui(saleStatus(receipt.payment_status))}}</VChip>
            <div v-for="(line, index) in receipt.lines" :key="index" class="d-flex justify-space-between ga-3 mb-3"><span>{{ line.product_name }}{{ line.variant_name ? ' · ' + line.variant_name : '' }}{{ line.packaging_name ? ' · ' + line.packaging_name : '' }} × {{ $number(line.quantity) }}</span><span class="text-no-wrap">{{ saleMoney(line.is_gift?0:line.total_minor) }}</span></div>
            <VDivider class="my-5" />
            <p v-if="receipt.promotion" class="text-body-1 mb-4">{{ receipt.promotion.name }} · −{{ saleMoney(receipt.discount_minor) }}</p>
            <dl class="record-details mb-6"><dt>{{$ui("Pajak")}} {{ receipt.tax_rate_bps / 100 }}%</dt><dd>{{ saleMoney(receipt.tax_minor) }}</dd><dt>{{$ui("Total")}}</dt><dd>{{ saleMoney(receipt.total_minor) }}</dd><dt>{{$ui("Metode")}}</dt><dd>{{ saleMethods.find(item => item.value === receipt?.method)?.title }}</dd><template v-if="receipt.payment_status === 'paid' && receipt.method === 'cash'"><dt>{{$ui("Uang diterima")}}</dt><dd>{{ saleMoney(receipt.received_minor ?? 0) }}</dd><dt>{{$ui("Kembalian")}}</dt><dd>{{ saleMoney(receipt.change_minor) }}</dd></template></dl>
            <SplitBill v-if="merchant && receipt.payment_status === 'pending' && splitRequested" :order="receipt" :merchant="merchant" @updated="async () => { receipt = await saleRequest(merchant!, 'orders/' + receipt!.id); }" /><VBtn v-if="receipt.bill_url" :href="receipt.bill_url" target="_blank" rel="noopener" prepend-icon="ri-printer-line" class="mr-3">{{$ui("Cetak bill")}}</VBtn><VBtn to="/orders" @click="receiptOpen = false">{{$ui("Lihat pesanan")}}</VBtn>
        </template>
    </FormDialog>
</template>

<style scoped>
.checkout-form { max-width: 100%; }
.checkout-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr); gap: 24px; }
.checkout-grid > section { min-width: 0; }
@media(max-width: 959px) { .checkout-grid { grid-template-columns: minmax(0, 1fr); gap: 24px; } }

.checkout-actions { position: sticky; bottom: -24px; z-index: 3; background: rgb(var(--v-theme-surface)); padding-block: 16px; margin-top: 24px; border-top: 1px solid rgba(var(--v-theme-on-surface), .12); }
</style>

<style scoped>.checkout-form :deep(.v-row){row-gap:0}.checkout-form :deep(.v-col){padding-block:8px}.checkout-grid>section{display:flex;flex-direction:column;gap:16px;align-self:start}.checkout-grid>section>.mb-5,.checkout-grid>section>.mb-6{margin-bottom:0!important}.checkout-grid :deep(.payment-summary){margin:0 0 8px}.checkout-actions{display:flex;gap:12px;flex-wrap:wrap;padding-top:16px}.checkout-form{padding-bottom:16px}</style>
