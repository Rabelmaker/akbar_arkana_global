<script setup lang="ts">
import { apiFetch } from './http';

import ListPagination from './ListPagination.vue';
import { computed, ref, watch } from 'vue';
import { useMerchantContext } from './merchantContext';
import FormDialog from './materialize/FormDialog.vue';
import { saleMoney, saleStatus } from './salesApi';
import { requestStatus, type CustomerRequest } from './customerOrderApi';
const pageSize = ref(10);

const context = useMerchantContext(); const merchant = computed(() => context.context?.active_merchant_id);
const rows = ref<CustomerRequest[]>([]); const page = ref(1); const last = ref(1); const filter = ref('pending');
const loading = ref(false); const saving = ref(false); const error = ref(''); const dialogError = ref(''); const open = ref(false);
const packaging = ref<Record<number, number | null>>({});
const selected = ref<CustomerRequest>(); const reason = ref(''); const rejecting = ref(false); const expected = ref(0);
let version = 0;
async function api(path = '', method = 'GET', body?: object) {
    const response = await apiFetch('/api/v1/customer-orders/' + merchant.value + path, { method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' }, body: body ? JSON.stringify(body) : undefined });
    const data = await response.json();
    if (!response.ok) { if (data.code === 'sale_price_changed') expected.value = data.total_minor; throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Permintaan gagal.'); }
    return data;
}
async function load(target = 1) {
    const current = ++version; if (!merchant.value) return; loading.value = true; error.value = '';
    try { const data = await api('?' + new URLSearchParams({ per_page: String(pageSize.value), page: String(target), status: filter.value })); if (current !== version) return; rows.value = data.data; page.value = data.current_page; last.value = data.last_page; }
    catch (failure) { if (current === version) error.value = (failure as Error).message; }
    finally { if (current === version) loading.value = false; }
}
watch([merchant, filter], () => { open.value = false; rows.value = []; void load(); }, { immediate: true });
async function inspect(row: CustomerRequest) {
    try { packaging.value = {}; selected.value = await api('/' + row.id); expected.value = selected.value!.total_minor; dialogError.value = ''; rejecting.value = false; reason.value = ''; open.value = true; }
    catch (failure) { error.value = (failure as Error).message; }
}
async function review() {
    if (!selected.value || saving.value) return; saving.value = true; dialogError.value = '';
    try { selected.value = await api('/' + selected.value.id + (rejecting.value ? '/reject' : '/accept'), 'POST', rejecting.value ? { reason: reason.value } : { expected_total_minor: expected.value, packaging: selected.value.lines.map((_, index) => packaging.value[index] ?? null) }); rejecting.value = false; await load(page.value); }
    catch (failure) { dialogError.value = (failure as Error).message; }
    finally { saving.value = false; }
}
</script>
<template>
    <div class="page-heading"><h1 class="text-h5 font-weight-medium">{{$ui("Pesanan pelanggan")}}</h1></div>
    <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
    <VCard><VCardText class="list-toolbar"><VSelect v-model="filter" :disabled="loading || !merchant" :label="$ui('Status permintaan')" class="cash-date-filter" :items="$uiOptions([{ title: 'Menunggu konfirmasi', value: 'pending' }, { title: 'Diterima', value: 'accepted' }, { title: 'Ditolak', value: 'rejected' }, { title: 'Semua', value: '' }])" /><span class="text-body-2 text-medium-emphasis">{{$ui("Penerimaan memerlukan shift aktif. Stok diperiksa kembali sebelum diproses.")}}</span></VCardText><VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memuat permintaan')" />
        <VTable v-if="rows.length" class="d-none d-md-block"><thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th><th>{{$ui("Nomor")}}</th><th>{{$ui("Pelanggan")}}</th><th>{{$ui("Status")}}</th><th>{{$ui("Total")}}</th><th class="text-end">{{$ui("Aksi")}}</th></tr></thead><tbody><tr v-for="(row, rowIndex) in rows" :key="row.id"><td class="row-number">{{ $number((page - 1) * pageSize + rowIndex + 1) }}</td><td>{{$ui("#QR")}}{{ row.id }}</td><td>{{ row.customer_name }}<div v-if="row.table_name" class="text-body-2 text-medium-emphasis">{{ row.table_name }}</div></td><td><VChip :color="row.status === 'pending' ? 'warning' : row.status === 'accepted' ? 'success' : 'secondary'" size="small" label>{{ requestStatus(row.status) }}</VChip></td><td>{{ saleMoney(row.total_minor) }}</td><td class="text-end"><VBtn icon="ri-file-list-3-line" variant="text" color="secondary" :aria-label="$ui('Lihat permintaan')" @click="inspect(row)" /></td></tr></tbody></VTable>
        <VExpansionPanels v-if="rows.length" variant="accordion" class="d-md-none"><VExpansionPanel v-for="(row, rowIndex) in rows" :key="row.id" :value="row.id" elevation="0"><VExpansionPanelTitle><span class="row-number mr-3">{{ $number((page - 1) * pageSize + rowIndex + 1) }}.</span><span class="mr-3">{{$ui("#QR")}}{{ row.id }} · {{ row.customer_name }}</span></VExpansionPanelTitle><VExpansionPanelText><dl class="record-details"><dt>{{$ui("Status")}}</dt><dd>{{ requestStatus(row.status) }}</dd><dt>{{$ui("Total")}}</dt><dd>{{ saleMoney(row.total_minor) }}</dd></dl><VBtn variant="tonal" class="mt-4" @click="inspect(row)">{{$ui("Lihat permintaan")}}</VBtn></VExpansionPanelText></VExpansionPanel></VExpansionPanels>
        <p v-if="!loading && !rows.length" class="list-empty">{{$ui("Belum ada permintaan pada status ini.")}}</p><ListPagination :page-size="pageSize" @update:page-size="pageSize = $event; load()" :model-value="page" @update:model-value="load" :length="last" :disabled="loading" />
    </VCard>
    <FormDialog v-model="open" :title="$ui(('Permintaan #QR' + (selected?.id ?? '')))" :busy="saving" :width="700">
        <VAlert v-if="dialogError" type="error" variant="tonal" class="mb-6" role="alert">{{ dialogError }}</VAlert>
        <template v-if="selected"><div class="d-flex ga-3 flex-wrap mb-6"><VChip label :color="selected.status === 'accepted' ? 'success' : 'secondary'">{{ requestStatus(selected.status) }}</VChip><VChip v-if="selected.order_status" label>{{$ui(saleStatus(selected.order_status))}}</VChip></div><p class="text-body-1">{{ selected.customer_name }}{{ selected.table_name ? ' · ' + selected.table_name : '' }}</p>
            <div v-for="(line, index) in selected.lines" :key="index" class="pos-cart-line"><div class="d-flex justify-space-between ga-3"><span>{{ line.product_name }}{{ line.variant_name ? ' · ' + line.variant_name : '' }}{{ line.packaging_name ? ' · ' + line.packaging_name : '' }} × {{ $number(line.quantity) }}</span><span class="text-no-wrap">{{ saleMoney(line.total_minor) }}</span></div><VSelect v-if="selected.status === 'pending' && line.packaging_options?.length" v-model="packaging[index]" :label="$ui('Alat / kemasan')" :items="$uiOptions(line.packaging_options.map(item => ({ title: item.name + (item.is_asset ? ' · Aset' : '') + (item.use_master_price ? (item.price_included ? ' · Include' : ' · +' + saleMoney(item.extra_price_minor ?? 0)) : item.price_minor !== null && item.price_minor !== undefined ? ' · ' + saleMoney(item.price_minor) : ''), value: item.id })))" class="mt-3" required /><p v-for="(option, optionIndex) in line.addons" :key="optionIndex" class="text-body-2 mb-0">{{ option.name }}</p></div><p v-if="selected.notes" class="mt-4">{{ selected.notes }}</p><p v-if="selected.rejection_reason" class="mt-4">{{ selected.rejection_reason }}</p><div class="d-flex justify-space-between text-subtitle-1 my-6"><span>{{$ui("Total konfirmasi")}}</span><strong>{{ saleMoney(selected.status === 'pending' ? expected : selected.total_minor) }}</strong></div>
            <form v-if="selected.status === 'pending'" @submit.prevent="review"><VTextarea v-if="rejecting" v-model="reason" :label="$ui('Alasan penolakan')" required maxlength="255" rows="3" class="mb-6" :disabled="saving" /><p v-if="!rejecting" class="text-body-2 text-medium-emphasis">{{$ui("Konfirmasi harga dan ketersediaan dengan pelanggan. Pembayaran belum dicatat saat menerima permintaan.")}}</p><div class="dialog-actions"><VBtn type="submit" :color="rejecting ? 'error' : 'primary'" :loading="saving">{{ rejecting ? $ui('Tolak permintaan') : $ui('Terima pesanan') }}</VBtn><VBtn variant="tonal" color="secondary" :disabled="saving" @click="rejecting = !rejecting">{{ rejecting ? $ui('Kembali') : $ui('Tolak') }}</VBtn></div></form>
            <VBtn v-if="selected.order_id" to="/orders" variant="tonal">{{$ui("Lanjutkan ke pesanan #")}}{{ selected.order_id }}</VBtn>
        </template>
    </FormDialog>
</template>
