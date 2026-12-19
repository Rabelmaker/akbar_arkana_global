<script setup lang="ts"> 
import Brand from './Brand.vue';

import { apiFetch } from './http';

import DigitalReceipt from "./DigitalReceipt.vue";
import { ref, watch, onBeforeUnmount, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import FileDropzone from './FileDropzone.vue';
import { saleRequestKey } from './salesApi';
import { notify } from './alerts';
import ThemeToggle from './ThemeToggle.vue';
import LanguageMenu from './LanguageMenu.vue';
import { usePreferences } from './preferences';
import { saleMoney, saleStatus, saleStatusColor } from './salesApi';
import { type CustomerRequest, requestStatus } from './customerOrderApi';
const route = useRoute(); const preferences = usePreferences();
const record = ref<CustomerRequest>(); const loading = ref(false); const error = ref('');
const proof = ref<File[]>([]), paymentBusy = ref(false);
let paymentKey = saleRequestKey(), uploadKey = saleRequestKey();
async function pay(upload = false) {
 if (!record.value || paymentBusy.value) return;
 paymentBusy.value = true;
 try {
  const body = new FormData(); if (upload && proof.value[0]) { body.append('proof', proof.value[0]); body.append('request_id', uploadKey); }
  const response = await apiFetch('/api/v1/customer-order-status/' + route.params.token + (upload ? '/proof' : '/qris'), { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '', ...(upload ? {} : { 'Content-Type': 'application/json' }) }, body: upload ? body : JSON.stringify({ request_id: paymentKey, expected_total_minor: record.value.total_minor }), referrerPolicy: 'no-referrer' });
  const data = await response.json(); if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message);
  paymentKey = saleRequestKey(); uploadKey = saleRequestKey(); proof.value = []; await load();
  if (upload) await notify('success', 'Bukti terkirim. Menunggu verifikasi kasir.');
 } catch (e) { await notify('error', (e as Error).message); } finally { paymentBusy.value = false; }
}
let active = true; let timer: ReturnType<typeof setTimeout> | undefined; let version = 0;
async function load() {
    if (!active) return; const current = ++version;
    loading.value = true; error.value = '';
    try {
        const response = await apiFetch('/api/v1/customer-order-status/' + route.params.token, { headers: { Accept: 'application/json' }, referrerPolicy: 'no-referrer' });
        if (!response.ok) throw new Error(response.status === 404 ? 'Tautan status tidak tersedia. Hubungi kasir dengan nomor pesanan Anda.' : 'Status gagal diperbarui. Coba kembali.');
        const body = await response.json(); if (active && current === version) record.value = body;
    } catch (failure) { if (active && current === version) error.value = (failure as Error).message; }
    finally {
        if (active && current === version) {
            loading.value = false;
            clearTimeout(timer);
            if (record.value?.status !== 'rejected' && !['completed', 'cancelled'].includes(record.value?.order_status ?? '')) timer = setTimeout(() => { if (!document.hidden) void load(); }, 15000);
        }
    }
}
function visible() { if (!document.hidden) void load(); }
watch(() => route.params.token, () => { record.value = undefined; void load(); }, { immediate: true });
onMounted(() => document.addEventListener('visibilitychange', visible));
onBeforeUnmount(() => { active = false; ++version; clearTimeout(timer); document.removeEventListener('visibilitychange', visible); });
</script>
<template>
    <main class="public-menu customer-status"><header class="public-menu-header"><Brand compact /><div class="d-flex"><LanguageMenu /><ThemeToggle /></div></header>
        <div class="page-heading"><h1 class="text-h4">{{$ui("Status pesanan")}} {{ record ? $ui('#QR') + record.id : '' }}</h1></div>
        <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
        <VCard v-if="record"><VCardText><div class="d-flex flex-wrap ga-3 mb-6"><VChip :color="record.status === 'rejected' ? 'error' : record.status === 'accepted' ? 'success' : 'warning'" label>{{ requestStatus(record.status) }}</VChip><VChip v-if="record.order_status" :color="saleStatusColor(record.order_status)" variant="tonal" label>{{$ui(saleStatus(record.order_status))}}</VChip><VChip v-if="record.status === 'accepted'" :color="record.payment_status === 'paid' ? 'success' : 'warning'" label>{{$ui(saleStatus(record.payment_status))}}</VChip></div>
            <p class="text-body-1 mb-6">{{ record.customer_name }}{{ record.table_name ? ' · ' + record.table_name : '' }} · {{ record.status === 'pending' ? $ui('Menunggu kasir mengonfirmasi harga dan ketersediaan. Belum ada pembayaran.') : record.status === 'rejected' ? record.rejection_reason : $ui('Pesanan sudah diterima. Pilih QRIS atau bayar di kasir.') }}</p>
            <div v-for="(line, index) in record.lines" :key="index" class="pos-cart-line"><div class="d-flex justify-space-between ga-3"><span>{{ line.product_name }} × {{ $number(line.quantity) }}</span><span class="text-no-wrap">{{ saleMoney(line.is_gift?0:line.total_minor) }}</span></div><p v-if="line.variant_name" class="text-body-2 mb-0 mt-2">{{ line.variant_name }}</p><p v-for="(option, optionIndex) in line.addons" :key="optionIndex" class="text-body-2 text-medium-emphasis mb-0">{{ option.name }}</p></div>
            <div class="d-flex justify-space-between text-subtitle-1 my-6"><span>{{$ui("Total termasuk pajak")}} {{ record.tax_rate_bps / 100 }}%</span><strong>{{ saleMoney(record.total_minor) }}</strong></div><VAlert v-if="record.total_minor !== record.original_total_minor" type="info" variant="tonal" class="mb-6">{{$ui("Harga dikonfirmasi kasir dari")}} {{ saleMoney(record.original_total_minor) }} {{$ui("menjadi")}} {{ saleMoney(record.total_minor) }}.</VAlert><p v-if="record.notes" class="text-body-2">{{ record.notes }}</p><VSheet v-if="record.status === 'accepted' && record.payment_status === 'pending' && record.order_status !== 'cancelled'" border rounded class="pa-5 mb-6"><h2 class="text-h6 mb-4">{{$ui("Pembayaran")}}</h2><template v-if="!record.qris || record.qris.status === 'rejected'"><VAlert v-if="record.qris?.reason" variant="tonal" type="warning" class="mb-4">{{ record.qris.reason }}</VAlert><p class="text-body-2 mb-4">{{$ui("Pastikan pilihan dan total pesanan sudah sesuai sebelum melanjutkan.")}}</p><div class="d-flex ga-3 flex-wrap"><VBtn :loading="paymentBusy" :disabled="record.total_minor <= 0" @click="pay()">{{$ui("Setujui total & bayar QRIS")}}</VBtn><VChip variant="tonal" color="secondary">{{$ui("Bayar di kasir: tunai / transfer")}}</VChip></div></template><template v-else-if="record.qris.status === 'awaiting_proof'"><VImg :src="'/api/v1/customer-order-status/' + route.params.token + '/qr'" height="260" contain alt="QRIS toko" class="mb-5" /><p class="text-body-1 text-center mb-6">{{$ui("Bayar tepat")}} {{ saleMoney(record.total_minor) }}</p><FileDropzone v-model="proof" :label="$ui('Bukti pembayaran QRIS')" accept="image/png,image/jpeg,image/webp" :max-mb="3" :disabled="paymentBusy" /><VBtn class="mt-5" :disabled="!proof.length" :loading="paymentBusy" @click="pay(true)">{{$ui("Kirim bukti pembayaran")}}</VBtn></template><VAlert v-else type="info" variant="tonal">{{$ui("Bukti pembayaran sedang diperiksa kasir. Pembayaran belum dinyatakan lunas.")}}</VAlert></VSheet><DigitalReceipt v-if="record.bill_url" :url="record.bill_url" /><p class="text-body-2 text-medium-emphasis mb-0">{{$ui("Simpan tautan ini untuk melihat perkembangan pesanan. Jangan membagikannya kepada orang lain.")}}</p>
        </VCardText></VCard>
    </main>
</template>
