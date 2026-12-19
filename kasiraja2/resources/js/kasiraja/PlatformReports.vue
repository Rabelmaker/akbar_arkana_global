<script setup lang="ts">
import { apiFetch } from './http';

import { useLiveFilters } from './useLiveFilters';

import { computed, onMounted, ref } from 'vue';

import ListPagination from './ListPagination.vue';

import { useArrayPagination } from './useArrayPagination';

import { saleMoney } from './salesApi';

type Report = { start: string; end: string; timezone: string; include_demo: boolean; as_of: string;

    daily: { date: string; payments: number; amount_minor: number; refunds: number; refund_minor: number; net_minor: number }[];

    totals: { payments: number; amount_minor: number; refunds: number; refund_minor: number; net_minor: number; paying_tenants: number };

    current: { active_tenants: number; trial_tenants: number; expired_tenants: number } };

const report = ref<Report>();

const start = ref(''), end = ref('');

const loading = ref(false), exporting = ref(false), error = ref('');

const days = computed(() => [...(report.value?.daily ?? [])].reverse());

const { listRows, listPage, listLast, listSize } = useArrayPagination(days);

const cards = computed(() => report.value ? [

    { label: 'Pembayaran terverifikasi', value: saleMoney(report.value.totals.amount_minor), icon: 'ri-bank-card-line' },

    { label: 'Refund / koreksi', value: saleMoney(report.value.totals.refund_minor), icon: 'ri-refund-2-line' },

    { label: 'Penerimaan bersih', value: saleMoney(report.value.totals.net_minor), icon: 'ri-wallet-3-line' },

    { label: 'Jumlah pembayaran', value: report.value.totals.payments, icon: 'ri-file-list-3-line' },



] : []);

function url(csv = false) {

    const source = csv ? report.value : { start: start.value, end: end.value, include_demo: false };

    const params = new URLSearchParams({ include_demo: source?.include_demo ? '1' : '0' });

    if (source?.start) params.set('start', source.start);

    if (source?.end) params.set('end', source.end);

    if (csv) params.set('format', 'csv');

    return '/api/v1/platform/subscription-report?' + params;

}

async function load() {

    if (loading.value) return; loading.value = true; error.value = '';

    try {

        const response = await apiFetch(url(), { headers: { Accept: 'application/json' } });

        const data = await response.json();

        if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Laporan gagal dimuat.');

        report.value = data; start.value = data.start; end.value = data.end; listPage.value = 1;

    } catch (e) { error.value = (e as Error).message; }

    finally { loading.value = false; }

}

async function download() {

    if (exporting.value || !report.value) return; exporting.value = true; error.value = '';

    try {

        const response = await apiFetch(url(true), { headers: { Accept: 'text/csv' } });

        if (!response.ok) throw new Error('CSV gagal diunduh. Coba lagi.');

        const link = document.createElement('a'), href = URL.createObjectURL(await response.blob());

        link.href = href; link.download = 'langganan-' + report.value.start + '-' + report.value.end + '.csv'; link.click();

        setTimeout(() => URL.revokeObjectURL(href), 1000);

    } catch (e) { error.value = (e as Error).message; }

    finally { exporting.value = false; }

}

onMounted(() => void load());


useLiveFilters([start, end], () => start.value && end.value && start.value <= end.value && load());
</script>

<template>

    <div class="page-heading"><div><h1 class="text-h4">{{$ui("Laporan langganan")}}</h1><p class="text-body-2 text-medium-emphasis mt-1">{{$ui("Rekap pembayaran yang diverifikasi Super Admin.")}}</p></div><VBtn variant="tonal" prepend-icon="ri-download-line" :loading="exporting" :disabled="loading || !report" @click="download">{{$ui("Ekspor CSV")}}</VBtn></div>

    <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>

    <VCard class="mb-6"><VCardText><form @submit.prevent="load"><VRow align="center"><VCol cols="12" sm="4"><VTextField v-model="start" :label="$ui('Tanggal mulai')" type="date" :disabled="loading" /></VCol><VCol cols="12" sm="4"><VTextField v-model="end" :label="$ui('Tanggal selesai')" type="date" :disabled="loading" /></VCol></VRow><p class="text-body-2 text-medium-emphasis mb-0">{{$ui("Zona waktu laporan:")}} {{ report?.timezone ?? $ui('Asia/Jakarta') }}</p></form></VCardText><VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memuat laporan')" /></VCard>

    <template v-if="report">

        <VAlert v-if="report.include_demo" type="warning" variant="tonal" class="mb-6">{{$ui("Laporan ini mencakup akun demo.")}}</VAlert>

        <p class="text-body-2 text-medium-emphasis mb-4">{{$ui("Periode pembayaran:")}} {{ report.start }} — {{ report.end }} · {{ report.timezone }}</p>

        <VRow class="mb-2"><VCol v-for="card in cards" :key="card.label" cols="12" sm="6" lg="3"><VCard height="100%"><VCardText class="d-flex align-center ga-4"><VAvatar color="secondary" variant="tonal" rounded size="44"><VIcon :icon="card.icon" /></VAvatar><div><p class="text-body-2 mb-1">{{$ui(card.label)}}</p><h2 class="text-h5">{{ card.value }}</h2></div></VCardText></VCard></VCol></VRow>

        <p v-if="report" class="text-body-2 text-medium-emphasis mb-4">{{$ui("Toko melakukan pembayaran")}}: {{report.totals.paying_tenants}}</p><VCard class="mb-6"><VCardTitle>{{$ui("Status langganan saat ini")}}</VCardTitle><VCardText><p class="text-body-2 text-medium-emphasis mb-4">{{$ui("Diperbarui")}} {{ new Date(report.as_of).toLocaleString('id-ID', { timeZone: report.timezone }) }} · {{ report.timezone }}</p><VRow><VCol v-for="[label, count] in [['Langganan aktif', report.current.active_tenants], ['Uji coba aktif', report.current.trial_tenants], ['Berakhir', report.current.expired_tenants]]" :key="String(label)" cols="12" sm="4"><p class="text-body-2 mb-1">{{ label }}</p><h3 class="text-h5">{{ count }}</h3></VCol></VRow></VCardText></VCard>

        <VCard><VCardTitle>{{$ui("Pembayaran harian")}}</VCardTitle><VCardSubtitle class="pb-5">{{$ui("Bruto mengikuti waktu verifikasi; refund mengikuti waktu pembalikan. Bersih bukan MRR atau laba.")}}</VCardSubtitle><VTable class="d-none d-md-block"><thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th><th scope="col">{{$ui("Tanggal")}}</th><th scope="col">{{$ui("Pembayaran")}}</th><th scope="col">{{$ui("Bruto")}}</th><th scope="col">{{$ui("Refund")}}</th><th scope="col">{{$ui("Bersih")}}</th></tr></thead><tbody><tr v-for="(day, index) in listRows" :key="day.date"><td class="row-number">{{ (listPage - 1) * listSize + index + 1 }}</td><td>{{ day.date }}</td><td>{{ day.payments }}</td><td>{{ saleMoney(day.amount_minor) }}</td><td>{{ saleMoney(day.refund_minor) }}</td><td>{{ saleMoney(day.net_minor) }}</td></tr></tbody></VTable><VExpansionPanels variant="accordion" class="d-md-none"><VExpansionPanel v-for="(day, index) in listRows" :key="day.date"><VExpansionPanelTitle><span class="row-number mr-3">{{ (listPage - 1) * listSize + index + 1 }}.</span>{{ day.date }} · {{ saleMoney(day.amount_minor) }}</VExpansionPanelTitle><VExpansionPanelText><dl class="record-details"><dt>{{$ui("Pembayaran")}}</dt><dd>{{ day.payments }}</dd><dt>{{$ui("Bruto")}}</dt><dd>{{ saleMoney(day.amount_minor) }}</dd><dt>{{$ui("Koreksi / refund")}}</dt><dd>{{ day.refunds }} · {{ saleMoney(day.refund_minor) }}</dd><dt>{{$ui("Bersih")}}</dt><dd>{{ saleMoney(day.net_minor) }}</dd></dl></VExpansionPanelText></VExpansionPanel></VExpansionPanels><ListPagination v-model:page-size="listSize" v-model="listPage" :length="listLast" :disabled="loading" /></VCard>

    </template>

</template>

