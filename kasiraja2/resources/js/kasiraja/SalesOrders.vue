<script setup lang="ts">
import { apiFetch } from './http';

import {useStoreAccess} from './useStoreAccess';
const {can}=useStoreAccess();
import ItemReadiness from './ItemReadiness.vue';
import PaymentSummary from './PaymentSummary.vue';
import PromotionSummary from './PromotionSummary.vue';
import {useRoute} from 'vue-router';
const route=useRoute();
import ProductGallery from './ProductGallery.vue';
import CustomerOrders from './CustomerOrders.vue';
const legacyPending=ref(0),legacyOpen=ref(false);
import { useLiveFilters } from './useLiveFilters';
import SplitBill from './SplitBill.vue';
import LoyaltyCustomer from './LoyaltyCustomer.vue';
import { loyaltyRequest } from './loyaltyApi';
import { notify } from './alerts';
import ListPagination from './ListPagination.vue';
import { computed, ref, watch } from 'vue';
import { useMerchantContext } from './merchantContext';
import FormDialog from './materialize/FormDialog.vue';
import { saleMethods, saleMoney, saleRequest, saleRequestKey, saleStatus, saleStatusColor, type SaleOrder } from './salesApi';

const linkedCustomer = ref<number | null>(null);
async function linkCustomer() { if (!merchant.value || !selected.value || !linkedCustomer.value) return; saving.value = true; try { await loyaltyRequest(merchant.value, 'orders/' + selected.value.id + '/customer', 'POST', { customer_id: linkedCustomer.value, request_id: saleRequestKey() }); selected.value = await saleRequest(merchant.value, 'orders/' + selected.value.id); await load(); await notify('success', 'Pelanggan dikaitkan ke pesanan.'); } catch (e) { await notify('error', (e as Error).message); } finally { saving.value = false; } }
const pageSize = ref(10);

const context = useMerchantContext();
const merchant = computed(() => context.context?.active_merchant_id);
const rows = ref<SaleOrder[]>([]);
const page = ref(1);
const last = ref(1);
const search = ref('');
const loading = ref(false);
const saving = ref(false);
const canRefund = ref(false);
const error = ref('');
const dialogError = ref('');
const selected = ref<SaleOrder>();
const mode = ref<'detail' | 'pay' | 'reverse'>('detail');
const dialogOpen = ref(false);
const method = ref('cash');
const received = ref('');
const confirmed = ref(false);
const reason = ref('');
const title = computed(() => mode.value === 'pay' ? 'Terima pembayaran' : mode.value === 'reverse'
    ? selected.value?.payment_status === 'paid' ? 'Pengembalian penuh' : 'Batalkan pesanan'
    : 'Pesanan #' + (selected.value?.id ?? ''));
const nextStatus = computed(() => ({ queued: 'preparing', preparing: 'ready', ready: 'completed' }[selected.value?.status ?? '']));
let loadVersion = 0;
let previousPayload = '';
let requestId = '';
function time(value: string) {
    const timezone = context.context?.merchants.find(item => item.id === merchant.value)?.timezone ?? 'Asia/Jakarta';
    return new Date(value.replace(' ', 'T') + 'Z').toLocaleString('id-ID', { timeZone: timezone });
}
async function load(target = 1) {
    const version = ++loadVersion;
    if (!merchant.value) return;
    loading.value = true;
    error.value = '';
    try {
        const data = await saleRequest(merchant.value, 'orders?' + new URLSearchParams({ per_page: String(pageSize.value), page: String(target), search: search.value }));
        if (version !== loadVersion) return;
        rows.value = data.orders.data; legacyPending.value=data.legacy_pending??0;
        page.value = data.orders.current_page;
        last.value = data.orders.last_page;
        canRefund.value = data.can_refund;
    } catch (failure) {
        if (version === loadVersion) error.value = (failure as Error).message;
    } finally {
        if (version === loadVersion) loading.value = false;
    }
}
watch(merchant, () => {
    dialogOpen.value = false;
    rows.value = [];
    void load();
}, { immediate: true });
watch([()=>route.query.order,merchant],async()=>{if(merchant.value && /^\d+$/.test(String(route.query.order??'')))await inspect({id:Number(route.query.order)} as SaleOrder);},{immediate:true});
async function refreshSelected() { if (!merchant.value || !selected.value) return; selected.value = await saleRequest(merchant.value, 'orders/' + selected.value.id); await load(page.value); }
async function inspect(order: SaleOrder) {
    linkedCustomer.value = null;
    if (!merchant.value) return;
    loading.value = true;
    try {
        selected.value = await saleRequest(merchant.value, 'orders/' + order.id);
        mode.value = 'detail';
        dialogError.value = '';
        dialogOpen.value = true;
        await apiFetch('/api/v1/order-notifications/'+merchant.value+'/read',{method:'POST',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content??''},body:JSON.stringify({order_id:selected.value!.id,cursor:(selected.value as any).notification_cursor??0})});
        window.dispatchEvent(new Event('kasiraja-notifications-read'));
    } catch (failure) {
        error.value = (failure as Error).message;
    } finally {
        loading.value = false;
    }
}
function action(next: 'pay' | 'reverse') {
    previousPayload = '';
    mode.value = next;
    dialogError.value = '';
    method.value = selected.value?.method ?? 'cash';
    received.value = '';
    reason.value = '';
    confirmed.value = false;
}
async function mutate(status?: string) {
    if (!merchant.value || !selected.value || saving.value) return;
    let path = 'orders/' + selected.value.id + '/';
    let body: object;
    if (status) {
        path += 'status';
        body = { status };
    } else if (mode.value === 'pay') {
        if (method.value !== 'cash' && !confirmed.value) return;
        path += 'pay';
        body = { method: method.value, received_amount: method.value === 'cash' ? received.value.trim().replace(',', '.') : null };
    } else {
        path += 'reverse';
        body = { reason: reason.value };
    }
    const fingerprint = path + JSON.stringify(body);
    if (fingerprint !== previousPayload) {
        requestId = saleRequestKey();
        previousPayload = fingerprint;
    }
    saving.value = true;
    dialogError.value = '';
    try {
        selected.value = await saleRequest(merchant.value, path, 'POST', { ...body, request_id: requestId });
        mode.value = 'detail';
        await load(page.value);
    } catch (failure) {
        dialogError.value = (failure as Error).message;
    } finally {
        saving.value = false;
    }
}

useLiveFilters([search], () => load());
async function reviewProof(approve: boolean) {
 if (!merchant.value || !selected.value || saving.value) return;
 if (!approve && !reason.value.trim()) { await notify('error', 'Isi alasan penolakan bukti.'); return; }
 saving.value = true;
 try { await saleRequest(merchant.value, 'orders/' + selected.value.id + '/proof-review', 'POST', { request_id: saleRequestKey(), approve, reason: approve ? null : reason.value }); selected.value = await saleRequest(merchant.value, 'orders/' + selected.value.id); await load(); await notify('success', approve ? 'Pembayaran QRIS dikonfirmasi.' : 'Bukti ditolak. Pelanggan dapat mengirim ulang.'); } catch (e) { await notify('error', (e as Error).message); } finally { saving.value = false; }
}
</script>

<template>
 <VBtn v-if="legacyPending" variant="tonal" class="mb-4" @click="legacyOpen=true">{{legacyPending}} {{$ui("permintaan lama perlu ditinjau")}}</VBtn><FormDialog v-model="legacyOpen" :title="$ui('Permintaan pesanan lama')" :width="1000"><CustomerOrders /></FormDialog>
    <div class="page-heading"><h1 class="text-h5 font-weight-medium">{{$ui("Pesanan")}}</h1><VBtn to="/pos" prepend-icon="ri-shopping-cart-line">{{$ui("Buka kasir")}}</VBtn></div>
    <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
    <VCard :aria-busy="loading">
        <VCardText class="list-toolbar"><form class="list-search" role="search" @submit.prevent="load()"><VTextField v-model="search" :label="$ui('Cari nomor, pelanggan, atau meja')" prepend-inner-icon="ri-search-line" maxlength="150" /></form></VCardText>
        <VDivider />
        <VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memuat pesanan')" />
        <VTable v-if="rows.length" class="d-none d-md-block">
            <thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th><th scope="col">{{$ui("Pesanan")}}</th><th scope="col">{{$ui("Waktu")}}</th><th scope="col">{{$ui("Status")}}</th><th scope="col">{{$ui("Pembayaran")}}</th><th scope="col">{{$ui("Total")}}</th><th scope="col" class="text-end">{{$ui("Aksi")}}</th></tr></thead>
            <tbody><tr v-for="(order, rowIndex) in rows" :key="order.id"><td class="row-number">{{ $number((page - 1) * pageSize + rowIndex + 1) }}</td>
                <td><span class="font-weight-medium">#{{ order.id }}</span><div class="text-body-2 text-medium-emphasis">{{ order.customer_name || order.table_name || 'Pelanggan umum' }}</div></td>
                <td>{{ time(order.created_at) }}</td>
                <td><VChip :color="saleStatusColor(order.status)" size="small" label>{{$ui(saleStatus(order.status))}}</VChip></td>
                <td><VChip :color="order.payment_status === 'paid' ? 'success' : order.payment_status === 'pending' ? 'warning' : 'secondary'" size="small" label>{{$ui(saleStatus(order.payment_status))}}</VChip></td>
                <td class="text-no-wrap">{{ saleMoney(order.total_minor) }}</td>
                <td class="text-end"><VBtn icon="ri-file-list-3-line" variant="text" color="secondary" size="small" :aria-label="$ui('Lihat pesanan')" :disabled="loading" @click="inspect(order)" /></td>
            </tr></tbody>
        </VTable>
        <VExpansionPanels v-if="rows.length" variant="accordion" class="d-md-none">
            <VExpansionPanel v-for="(order, rowIndex) in rows" :key="order.id" :value="order.id" elevation="0">
                <VExpansionPanelTitle><span class="row-number mr-3">{{ $number((page - 1) * pageSize + rowIndex + 1) }}.</span><span class="mr-3">#{{ order.id }}</span><VChip class="mr-2" :color="saleStatusColor(order.status)" size="small" label>{{$ui(saleStatus(order.status))}}</VChip><VChip :color="order.payment_status === 'paid' ? 'success' : 'secondary'" size="small" label>{{$ui(saleStatus(order.payment_status))}}</VChip></VExpansionPanelTitle>
                <VExpansionPanelText><dl class="record-details"><dt>{{$ui("Waktu")}}</dt><dd>{{ time(order.created_at) }}</dd><dt>{{$ui("Pelanggan")}}</dt><dd>{{ order.customer_name ?? $ui('Umum') }}</dd><dt>{{$ui("Meja")}}</dt><dd>{{ order.table_name ?? '—' }}</dd><dt>{{$ui("Status")}}</dt><dd>{{$ui(saleStatus(order.status))}}</dd><dt>{{$ui("Total")}}</dt><dd>{{ saleMoney(order.total_minor) }}</dd></dl><VBtn variant="tonal" size="small" class="mt-4" @click="inspect(order)">{{$ui("Lihat pesanan")}}</VBtn></VExpansionPanelText>
            </VExpansionPanel>
        </VExpansionPanels>
        <p v-if="!loading && !rows.length" class="list-empty" role="status">{{$ui("Belum ada pesanan untuk pencarian ini.")}}</p>
        <ListPagination :page-size="pageSize" @update:page-size="pageSize = $event; load()" :model-value="page" @update:model-value="load" :length="last" :disabled="loading" />
    </VCard>
    <FormDialog v-model="dialogOpen" :title="$ui((title))" :busy="saving" :width="1000">
<VSheet v-if="selected?.qris?.status === 'review' && selected.payment_status === 'pending'" border rounded class="pa-5 mb-6"><h3 class="text-h6 mb-4">{{$ui("Verifikasi QRIS")}}</h3><VImg :src="'/api/v1/pos/' + merchant + '/orders/' + selected.id + '/proof'" height="280" contain alt="Bukti pembayaran" class="mb-4" /><VTextarea v-model="reason" :label="$ui('Alasan jika menolak bukti')" rows="2" maxlength="500" class="mb-4" /><div class="d-flex ga-3 flex-wrap"><VBtn :loading="saving" @click="reviewProof(true)">{{$ui("Konfirmasi pembayaran")}}</VBtn><VBtn variant="tonal" color="error" :disabled="saving" @click="reviewProof(false)">{{$ui("Tolak bukti")}}</VBtn></div></VSheet><div class="d-flex align-center flex-wrap ga-3 mb-6"><VBtn v-if="selected?.bill_url" :href="selected.bill_url" target="_blank" rel="noopener" prepend-icon="ri-printer-line">{{$ui("Cetak bill")}}</VBtn><VBtn v-if="merchant&&selected&&selected.payment_status==='paid'&&can('kitchen.print')" variant="tonal" prepend-icon="ri-printer-line" :href="'/kitchen-ticket/'+merchant+'/'+selected.id" target="_blank" rel="noopener">{{$ui("Cetak tiket dapur")}}</VBtn></div>

        <VAlert v-if="dialogError" type="error" variant="tonal" class="mb-6" role="alert">{{ dialogError }}</VAlert>
        <template v-if="selected && mode === 'detail'">
            <div class="d-flex flex-wrap ga-3 mb-6"><VChip :color="saleStatusColor(selected.status)" label>{{$ui(saleStatus(selected.status))}}</VChip><VChip :color="selected.payment_status === 'paid' ? 'success' : 'secondary'" label>{{$ui(saleStatus(selected.payment_status))}}</VChip></div>
            <dl class="record-details mb-6"><dt>{{$ui("Pelanggan")}}</dt><dd>{{ selected.customer_name ?? $ui('Umum') }}</dd><dt>{{$ui("Meja")}}</dt><dd>{{ selected.table_name ?? '—' }}</dd><dt>{{$ui("Kasir")}}</dt><dd>{{ selected.cashier_name }}</dd><dt>{{$ui("Waktu")}}</dt><dd>{{ time(selected.created_at) }}</dd><dt>{{$ui("Metode")}}</dt><dd>{{ saleMethods.find(item => item.value === selected?.method)?.title }}</dd></dl>
            <div v-if="merchant && selected.payment_status === 'pending' && selected.status !== 'cancelled' && !selected.reward_voucher_id" class="mb-5"><LoyaltyCustomer v-model="linkedCustomer" :merchant="merchant" :disabled="saving" :rewards="false" /><VBtn class="mt-3" size="small" variant="tonal" :disabled="!linkedCustomer || saving" @click="linkCustomer">{{$ui("Kaitkan pelanggan")}}</VBtn></div>
            <VSheet v-for="(line, index) in selected.lines" :key="index" border rounded class="pa-4 mb-3 order-item-card">
                <ProductGallery :url="line.gallery_url" :name="line.product_name" compact/><div class="order-item-copy"><div class="d-flex justify-space-between ga-3"><span class="font-weight-medium">{{ line.product_name }} × {{ $number(line.quantity) }}</span><span class="text-no-wrap">{{ saleMoney(line.is_gift?0:line.total_minor) }}</span></div>
                <p v-if="line.packaging_name" class="text-body-2 text-medium-emphasis mb-0 mt-1">{{ line.packaging_name }}{{ line.packaging_is_asset ? $ui(' · Aset') : '' }}</p>
                <p v-if="line.variant_name" class="text-body-2 text-medium-emphasis mb-0 mt-1">{{ line.variant_name }}</p>
                <p v-for="(addon, optionIndex) in line.addons" :key="optionIndex" class="text-body-2 text-medium-emphasis mb-0">{{ addon.group_name }} · {{ addon.name }}</p>
            <ItemReadiness v-if="selected.payment_status==='paid'" :ready="line.ready_quantity" :quantity="line.quantity" class="mt-3"/></div></VSheet>
            <PaymentSummary :subtotal="selected.subtotal_minor??selected.total_minor" :discount="selected.discount_minor" :tax="selected.tax_minor" :total="selected.total_minor" :promotion="selected.promotion?.name"/>
            <p v-if="selected.notes" class="text-body-1 mb-4">{{ selected.notes }}</p>
            <VAlert v-if="selected.reversal_reason" color="secondary" variant="tonal" class="mb-6">{{ selected.reversal_reason }}</VAlert>
            <PromotionSummary v-if="selected" :promotion="selected.promotion"/><SplitBill v-if="merchant && (selected.origin === 'public' || (selected.parts?.length ?? 0) > 1 || selected.split_mode === 'amount' || selected.split_mode === 'items')" :order="selected" :merchant="merchant" @updated="refreshSelected" /><div v-if="selected.status !== 'cancelled'" class="dialog-actions">
                <VBtn v-if="selected.payment_status === 'pending' && selected.origin !== 'public' && (selected.parts?.length ?? 0) <= 1 && (!selected.split_mode || selected.split_mode === 'full')" @click="action('pay')">{{$ui("Terima pembayaran")}}</VBtn>
                <VBtn v-if="nextStatus && selected.payment_status === 'paid'" variant="tonal" :loading="saving" @click="mutate(nextStatus)">{{ { preparing: 'Mulai siapkan', ready: 'Tandai siap', completed: 'Selesaikan pesanan' }[nextStatus] }}</VBtn>
                <VBtn v-if="!selected.gateway_paid && (selected.payment_status === 'pending' || (selected.payment_status === 'paid' && canRefund))" variant="text" color="error" @click="action('reverse')">{{ selected.payment_status === 'paid' ? $ui('Pengembalian penuh') : $ui('Batalkan pesanan') }}</VBtn>
            </div>
        </template>
        <form v-else-if="selected && mode === 'pay'" @submit.prevent="mutate()">
            <p class="text-h5 mb-6">{{$ui("Total")}} {{ saleMoney(selected.total_minor) }}</p>
            <VSelect v-model="method" :label="$ui('Metode pembayaran')" :items="$uiOptions(saleMethods)" class="mb-6" :disabled="saving" @update:model-value="confirmed = false" />
            <NumberInput :precision="2" v-if="method === 'cash' && selected.total_minor > 0" v-model="received" :label="$ui('Uang diterima')" prefix="Rp"  required class="mb-6" :disabled="saving" autofocus />
            <VCheckbox v-else-if="method !== 'cash'" v-model="confirmed" :label="$ui('Pembayaran sudah diterima dan diverifikasi')" class="mb-6" :disabled="saving" />
            <div class="dialog-actions"><VBtn type="submit" :loading="saving" :disabled="method !== 'cash' && !confirmed">{{$ui("Simpan pembayaran")}}</VBtn><VBtn variant="tonal" color="secondary" :disabled="saving" @click="mode = 'detail'">{{$ui("Kembali")}}</VBtn></div>
        </form>
        <form v-else-if="selected && mode === 'reverse'" @submit.prevent="mutate()">
            <p class="text-body-1 mb-6">{{ selected.payment_status === 'paid' ? $ui('Pengembalian penuh') : $ui('Pembatalan') }} {{$ui("untuk pesanan #")}}{{ selected.id }} · {{ saleMoney(selected.total_minor) }}</p>
            <VTextarea v-model="reason" :label="$ui('Alasan')" maxlength="255" rows="3" required class="mb-6" :disabled="saving" autofocus />
            <div class="dialog-actions"><VBtn type="submit" color="error" :loading="saving">{{ selected.payment_status === 'paid' ? $ui('Catat pengembalian') : $ui('Batalkan pesanan') }}</VBtn><VBtn variant="tonal" color="secondary" :disabled="saving" @click="mode = 'detail'">{{$ui("Kembali")}}</VBtn></div>
        </form>
    </FormDialog>
</template>

<style scoped>.order-item-card{display:grid;grid-template-columns:auto minmax(0,1fr);gap:16px;align-items:start;flex-shrink:0}.order-item-copy{min-width:0;overflow-wrap:anywhere}.order-item-copy>div>span:first-child{min-width:0}@media(max-width:599px){.order-item-card{gap:12px}.order-item-copy>div{flex-wrap:wrap}}</style>
