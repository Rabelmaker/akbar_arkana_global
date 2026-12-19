<script setup lang="ts">
import { apiFetch } from './http';

import { computed, ref, watch } from 'vue';
import { catalogRequest } from './catalogApi';
import { saleRequestKey } from './salesApi';
import { notify } from './alerts';
import FormDialog from './materialize/FormDialog.vue';
import { useArrayPagination } from './useArrayPagination';
import ListPagination from './ListPagination.vue';

type Stock = { variant_id: number | null; name: string; sku: string; is_active: boolean; inventory_item_id: number | null; stock_units: number; minimum_stock: number };
type Movement = { id: number; delta_units: number; balance_units: number; note: string; created_at: string };
const props = withDefaults(defineProps<{ merchant: number; product: number; embedded?: boolean }>(), { embedded: false });
const items = ref<Stock[]>([]), selected = ref<Stock>(), open = ref(false), loading = ref(false), busy = ref(false), error = ref('');
const movements = ref<Movement[]>([]), page = ref(1), last = ref(1), pageSize = ref(10);
const stockSearch = ref('');
const filtered = computed(() => items.value.filter(item => (item.name + ' ' + item.sku).toLowerCase().includes(String(stockSearch.value ?? '').toLowerCase())));
const { listRows, listPage, listLast, listSize } = useArrayPagination(filtered);
const form = ref({ direction: 'in', quantity: '', note: '' });
const minimum = ref('0');
const alerts = computed(() => items.value.filter(item => item.is_active && item.stock_units / 10000 <= item.minimum_stock));
let key = '', signature = '';
async function load() {
    loading.value = true; error.value = '';
    try { const response = await catalogRequest(props.merchant, 'products/' + props.product + '/stock'); if (!response.ok) throw new Error('Stok produk gagal dimuat.'); items.value = (await response.json()).items; }
    catch (e) { error.value = (e as Error).message; } finally { loading.value = false; }
}
let historyVersion = 0;
async function history(target = 1) {
    const version = ++historyVersion;
    movements.value = []; page.value = target; last.value = 1;
    if (!selected.value?.inventory_item_id) return;
    try {
        const response = await apiFetch('/api/v1/operations/' + props.merchant + '/inventory/' + selected.value.inventory_item_id + '/movements?' + new URLSearchParams({ page: String(target), per_page: String(pageSize.value) }), { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Riwayat stok gagal dimuat.');
        const data = await response.json(); if (version !== historyVersion) return; movements.value = data.data; page.value = data.current_page; last.value = data.last_page;
    } catch (e) { if (version === historyVersion) await notify('error', (e as Error).message); }
}
async function inspect(item: Stock) {
    selected.value = item; minimum.value = String(item.minimum_stock); form.value = { direction: 'in', quantity: '', note: '' }; key = ''; signature = ''; open.value = true;
    try { await history(1); } catch (e) { await notify('error', (e as Error).message); }
}
async function save() {
    if (!selected.value || busy.value) return;
    busy.value = true;
    try {
        const payload = { ...form.value, variant_id: selected.value.variant_id };
        const next = JSON.stringify(payload); if (next !== signature) { signature = next; key = saleRequestKey(); }
        const response = await catalogRequest(props.merchant, 'products/' + props.product + '/stock', 'POST', { ...payload, request_id: key });
        const data = await response.json(); if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Stok gagal disimpan.');
        await load(); selected.value = items.value.find(item => item.variant_id === payload.variant_id); form.value.quantity = ''; form.value.note = ''; signature = ''; key = '';
        await history(1); await notify('success', 'Mutasi stok produk berhasil disimpan.');
    } catch (e) { await notify('error', (e as Error).message); } finally { busy.value = false; }
}
async function saveMinimum() {
    if (!selected.value || busy.value) return;
    busy.value = true;
    try {
        const variant = selected.value.variant_id;
        const response = await catalogRequest(props.merchant, 'products/' + props.product + '/stock/minimum', 'PUT', { variant_id: variant, minimum_stock: minimum.value || '0' });
        const data = await response.json(); if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Batas stok gagal disimpan.');
        items.value = data.items; selected.value = items.value.find(item => item.variant_id === variant);
        await notify('success', 'Stok minimal berhasil disimpan.');
    } catch (e) { await notify('error', (e as Error).message); } finally { busy.value = false; }
}
watch(() => [props.merchant, props.product], () => { open.value = false; void load(); }, { immediate: true });
</script>
<template>
    <VCard :class="{ 'mt-6': !embedded }" :flat="embedded"><VCardTitle v-if="!embedded">{{$ui("Stok produk")}}</VCardTitle><VCardSubtitle class="pb-4">{{$ui("Stok toko aktif · jumlah unit siap dijual")}}</VCardSubtitle><VProgressLinear v-if="loading" indeterminate /><VCardText v-if="error"><VAlert type="error" variant="tonal">{{ error }}</VAlert></VCardText>
        <VCardText v-if="alerts.length"><VAlert type="warning" variant="tonal" role="status">{{ $number(alerts.length) }} {{$ui("stok berada pada atau di bawah batas minimal.")}}</VAlert></VCardText><VCardText v-if="items.length > 10"><VTextField v-model="stockSearch" :label="$ui('Cari nama varian atau SKU')" hide-details clearable @click:clear="stockSearch = ''" /></VCardText><VList lines="two"><VListItem v-for="item in listRows" :key="item.variant_id ?? 0" :title="item.name" :subtitle="$ui((item.sku + ' · Min. ' + $number(item.minimum_stock)))"><template #append><div class="d-flex align-center ga-3"><VChip v-if="!item.is_active" size="x-small" color="secondary" variant="tonal">{{$ui("Nonaktif")}}</VChip><VChip :color="item.stock_units <= 0 ? 'error' : item.stock_units / 10000 <= item.minimum_stock ? 'warning' : 'success'" size="small" variant="tonal">{{ $number(item.stock_units / 10000) }} {{$ui("unit")}}</VChip><VBtn icon="ri-stack-line" variant="text" :aria-label="$ui(('Kelola stok ' + item.name))" :disabled="busy" @click="inspect(item)" /></div></template></VListItem></VList><ListPagination v-model="listPage" v-model:page-size="listSize" :length="listLast" :disabled="loading || busy" />
    </VCard>
    <FormDialog v-model="open" :title="$ui(('Stok · ' + (selected?.name ?? '')))" :busy="busy" :width="760"><p class="text-body-2 mb-5">{{$ui("Stok saat ini:")}} <strong>{{ $number((selected?.stock_units ?? 0) / 10000) }} {{$ui("unit")}}</strong></p><form class="d-flex flex-wrap align-center ga-3 mb-6" @submit.prevent="saveMinimum"><NumberInput v-model="minimum" :precision="0" :label="$ui('Stok minimal')" min="0" max="9999999999" :disabled="busy" hide-details /><VBtn type="submit" variant="tonal" :loading="busy">{{$ui("Simpan batas")}}</VBtn></form><VDivider class="mb-6" /><form @submit.prevent="save"><VRow><VCol cols="12" sm="6"><VSelect v-model="form.direction" :label="$ui('Jenis mutasi')" :items="$uiOptions([{ title: 'Stok masuk', value: 'in' }, { title: 'Stok keluar', value: 'out' }])" :disabled="busy" /></VCol><VCol cols="12" sm="6"><NumberInput v-model="form.quantity" :precision="0" :label="$ui('Jumlah unit')" min="1" max="9999999999" required :disabled="busy" /></VCol><VCol cols="12"><VTextField v-model="form.note" :label="$ui('Catatan')" maxlength="255" required :disabled="busy" /></VCol></VRow><div class="d-flex justify-end ga-3 mt-5"><VBtn variant="tonal" color="secondary" :disabled="busy" @click="open = false">{{$ui("Tutup")}}</VBtn><VBtn type="submit" :loading="busy">{{$ui("Simpan mutasi")}}</VBtn></div></form><VDivider class="my-6" /><h3 class="text-subtitle-1 mb-3">{{$ui("Riwayat mutasi")}}</h3><VList lines="two"><VListItem v-for="movement in movements" :key="movement.id" :title="movement.note" :subtitle="$ui((new Date(movement.created_at.replace(' ', 'T') + 'Z').toLocaleString('id-ID')))"><template #append><span :class="movement.delta_units > 0 ? 'text-success' : 'text-error'">{{ movement.delta_units > 0 ? '+' : '' }}{{ $number(movement.delta_units / 10000) }}</span></template></VListItem></VList><p v-if="!movements.length" class="text-body-2 text-medium-emphasis">{{$ui("Belum ada mutasi stok.")}}</p><ListPagination :model-value="page" :length="last" :page-size="pageSize" :disabled="busy" @update:model-value="history" @update:page-size="pageSize = $event; history(1)" /></FormDialog>
</template>
