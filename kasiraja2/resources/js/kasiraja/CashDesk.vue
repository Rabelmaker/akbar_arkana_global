<script setup lang="ts">
import { apiFetch } from './http';

import { useLiveFilters } from './useLiveFilters';
import { usePreferences } from './preferences';
import ListPagination from './ListPagination.vue';
import { computed, ref, watch } from 'vue';
import { useMerchantContext } from './merchantContext';
import FormDialog from './materialize/FormDialog.vue';

const pageSize = ref(10);

const props = defineProps<{ mode: 'shifts' | 'cashflow' }>();
type Totals = {
    income_minor: number;
    expense_minor: number;
    net_minor: number;
    methods: Record<string, { in_minor: number; out_minor: number }>;
};
type Summary = Totals & { sales?: Totals; opening_minor: number; expected_cash_minor: number };
type Shift = {
    id: number; name: string; cashier_name: string; opened_at: string; closed_at: string | null;
    opening_minor: number; actual_minor: number | null; difference_minor: number | null;
    closed_by_name: string | null; notes: string | null; next_shift_id: number | null;
    summary: Summary | null; can_close: boolean; can_rollover: boolean;
};
type Entry = {
    id: number; title: string; direction: 'in' | 'out'; method: string; category: string;
    amount_minor: number; occurred_at: string; created_at: string; user_name: string; notes: string | null;
    shift_id: number | null; shift_name: string | null; voided_at: string | null;
    voided_by_name: string | null; void_reason: string | null; replaces_id: number | null; can_edit: boolean;
};
type Dialog = 'open' | 'close' | 'entry' | 'void' | 'shift-detail' | 'entry-detail';
const methods = [
    { title: 'Tunai', value: 'cash' }, { title: 'Transfer', value: 'transfer' },
    { title: 'QRIS', value: 'qris_static' },
];
const categories = [
    { title: 'Modal', value: 'capital' }, { title: 'Perbaikan', value: 'repair' },
    { title: 'Makan karyawan', value: 'staff_meal' }, { title: 'Gratis / kompensasi', value: 'complimentary' },
    { title: 'Bahan rusak', value: 'spoilage' }, { title: 'Operasional', value: 'utility' },
    { title: 'Lainnya', value: 'other' },
];
const context = useMerchantContext();
const base = computed(() => context.context?.active_merchant_id ? '/api/v1/cash/' + context.context.active_merchant_id + '/' : '');
const title = computed(() => props.mode === 'shifts' ? 'Shift kasir' : 'Cashflow harian');
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const notice = ref('');
const timezone = ref('Asia/Jakarta');
const localNow = ref('');
const day = ref('');
const search = ref('');
const page = ref(1);
const lastPage = ref(1);
const current = ref<Shift | null>(null);
const history = ref<Shift[]>([]);
const entries = ref<Entry[]>([]);
const totals = ref<Totals>();
const activeShifts = ref<{ id: number; name: string; cashier_name: string }[]>([]);
const canOpen = ref(false);
const dialog = ref<Dialog | null>(null);
const dialogError = ref('');
const selectedShift = ref<Shift>();
const selectedEntry = ref<Entry>();
const shiftForm = ref({ name: '', opening_amount: '0' });
const closeForm = ref({ actual_amount: '', notes: '', rollover: false, next_name: '', next_opening: '0' });
const emptyEntry = () => ({
    title: '', direction: 'out' as 'in' | 'out', method: 'cash', category: 'utility',
    amount: '', occurred_at: localNow.value, shift_id: null as number | null, notes: '', reason: '',
});
const entryForm = ref(emptyEntry());
const reason = ref('');
const isDialogOpen = computed({
    get: () => dialog.value !== null,
    set: (open: boolean) => { if (!open) dialog.value = null; },
});
const dialogTitle = computed(() => {
    if (dialog.value === 'open') return 'Buka shift';
    if (dialog.value === 'close') return closeForm.value.rollover ? 'Ganti shift' : 'Tutup shift';
    if (dialog.value === 'entry') return selectedEntry.value ? 'Koreksi catatan' : 'Catat cashflow';
    if (dialog.value === 'void') return 'Batalkan catatan';
    if (dialog.value === 'entry-detail') return 'Detail cashflow';
    return 'Ringkasan shift';
});
const money = (minor: number | null | undefined) => new Intl.NumberFormat(usePreferences().locale === 'en' ? 'en-ID' : 'id-ID', {
    style: 'currency', currency: 'IDR', minimumFractionDigits: Number(minor) % 100 === 0 ? 0 : 2,
}).format(Number(minor ?? 0) / 100);
const methodName = (method: string) => methods.find(item => item.value === method)?.title ?? method;
const categoryName = (category: string) => categories.find(item => item.value === category)?.title ?? category;
function dateValue(value: string): Date {
    return new Date(value.replace(' ', 'T') + (/[Zz]|[+-]\d{2}:\d{2}$/.test(value) ? '' : 'Z'));
}
function time(value: string | null | undefined) {
    return value ? new Intl.DateTimeFormat('id-ID', {
        timeZone: timezone.value, day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
    }).format(dateValue(value)) : '—';
}
function localInput(value: string) {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: timezone.value, year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).formatToParts(dateValue(value));
    const part = (name: string) => parts.find(item => item.type === name)?.value ?? '';
    return part('year') + '-' + part('month') + '-' + part('day') + 'T' + part('hour') + ':' + part('minute');
}
const normalizeAmount = (value: string) => value.trim().replace(',', '.');
async function request(path: string, method = 'GET', body?: object) {
    const response = await apiFetch(base.value + path, {
        method,
        headers: {
            Accept: 'application/json', 'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    const json = await response.json();
    if (!response.ok) throw new Error(Object.values(json.errors ?? {}).flat().join(' ') || json.message || 'Permintaan gagal. Coba lagi.');
    return json;
}
let loadVersion = 0;
async function load(target = 1) {
    const version = ++loadVersion;
    if (!base.value) return;
    loading.value = true;
    error.value = '';
    try {
        const params = new URLSearchParams({ per_page: String(pageSize.value), page: String(target) });
        if (props.mode === 'cashflow') {
            if (day.value) params.set('date', day.value);
            if (search.value) params.set('search', search.value);
        }
        const data = await request((props.mode === 'shifts' ? 'shifts' : 'entries') + '?' + params);
        if (version !== loadVersion) return;
        timezone.value = data.timezone;
        if (props.mode === 'shifts') {
            current.value = data.current;
            history.value = data.history.data;
            page.value = data.history.current_page;
            lastPage.value = data.history.last_page;
            canOpen.value = data.can_open;
        } else {
            entries.value = data.entries.data;
            totals.value = data.totals;
            day.value = data.date;
            localNow.value = data.local_now;
            activeShifts.value = data.active_shifts;
            page.value = data.entries.current_page;
            lastPage.value = data.entries.last_page;
        }
    } catch (failure) {
        if (version === loadVersion) error.value = (failure as Error).message;
    } finally {
        if (version === loadVersion) loading.value = false;
    }
}
watch([base, () => props.mode], () => {
    dialog.value = null;
    current.value = null;
    history.value = [];
    entries.value = [];
    totals.value = undefined;
    notice.value = '';
    day.value = '';
    search.value = '';
    void load();
}, { immediate: true });

let previousPayload = '';
let requestId = '';
function begin(action: Dialog) {
    previousPayload = '';
    dialogError.value = '';
    reason.value = '';
    dialog.value = action;
}
function openShift() {
    shiftForm.value = { name: '', opening_amount: '0' };
    begin('open');
}
async function inspectShift(shift: Shift, closing = false, rollover = false) {
    if (loading.value || saving.value) return;
    loading.value = true;
    try {
        selectedShift.value = await request('shifts/' + shift.id);
        closeForm.value = { actual_amount: '', notes: '', rollover, next_name: '', next_opening: '0' };
        begin(closing ? 'close' : 'shift-detail');
    } catch (failure) {
        error.value = (failure as Error).message;
    } finally {
        loading.value = false;
    }
}
function openEntry(entry?: Entry) {
    selectedEntry.value = entry;
    entryForm.value = entry ? {
        title: entry.title, direction: entry.direction, method: entry.method, category: entry.category,
        amount: (entry.amount_minor / 100).toFixed(2), occurred_at: localInput(entry.occurred_at),
        shift_id: entry.shift_id, notes: entry.notes ?? '', reason: '',
    } : emptyEntry();
    begin('entry');
}
function inspectEntry(entry: Entry, cancelling = false) {
    selectedEntry.value = entry;
    begin(cancelling ? 'void' : 'entry-detail');
}
async function submit() {
    if (saving.value) return;
    let path = 'shifts';
    let method = 'POST';
    let body: Record<string, unknown>;
    if (dialog.value === 'open') {
        body = { name: shiftForm.value.name, opening_amount: normalizeAmount(shiftForm.value.opening_amount) };
    } else if (dialog.value === 'close' && selectedShift.value) {
        path = 'shifts/' + selectedShift.value.id + '/close';
        body = {
            actual_amount: normalizeAmount(closeForm.value.actual_amount), notes: closeForm.value.notes || null,
            next_shift: closeForm.value.rollover ? {
                name: closeForm.value.next_name, opening_amount: normalizeAmount(closeForm.value.next_opening),
            } : null,
        };
    } else if (dialog.value === 'entry') {
        path = 'entries' + (selectedEntry.value ? '/' + selectedEntry.value.id : '');
        method = selectedEntry.value ? 'PUT' : 'POST';
        body = { ...entryForm.value, amount: normalizeAmount(entryForm.value.amount), notes: entryForm.value.notes || null };
    } else if (dialog.value === 'void' && selectedEntry.value) {
        path = 'entries/' + selectedEntry.value.id + '/void';
        body = { reason: reason.value };
    } else {
        return;
    }
    const fingerprint = path + JSON.stringify(body);
    if (fingerprint !== previousPayload) {
        requestId = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
        previousPayload = fingerprint;
    }
    saving.value = true;
    dialogError.value = '';
    try {
        await request(path, method, { ...body, request_id: requestId });
        dialog.value = null;
        notice.value = 'Perubahan tersimpan.';
        await load();
    } catch (failure) {
        dialogError.value = (failure as Error).message;
    } finally {
        saving.value = false;
    }
}

useLiveFilters([search, day], () => load());
</script>

<template>
    <div class="page-heading">
        <h1 class="text-h5 font-weight-medium">{{$ui(title)}}</h1>
        <VBtn v-if="mode === 'shifts' && !current" prepend-icon="ri-play-circle-line" :disabled="loading || !base || !canOpen" @click="openShift">{{$ui("Buka shift")}}</VBtn>
        <VBtn v-if="mode === 'cashflow'" prepend-icon="ri-add-line" :disabled="loading || !base" @click="openEntry()">{{$ui("Catat cashflow")}}</VBtn>
    </div>
    <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
    <VAlert v-if="notice" type="success" variant="tonal" class="mb-6" role="status" closable>{{ notice }}</VAlert>
    <VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memuat kas')" class="mb-6" />
    <p v-if="!base" class="text-body-1 text-medium-emphasis">{{$ui("Pilih toko untuk melihat data.")}}</p>

    <template v-if="mode === 'shifts' && base">
        <VCard v-if="current" class="mb-6">
            <VCardText class="list-toolbar">
                <div><h2 class="text-h5 mb-1">{{ current.name }} <VChip color="success" size="small" label class="ml-2">{{$ui("Aktif")}}</VChip></h2><p class="text-body-2 text-medium-emphasis mb-0">{{ current.cashier_name }} · {{ time(current.opened_at) }}</p></div>
                <div class="d-flex flex-wrap ga-3">
                    <VBtn variant="tonal" color="secondary" :disabled="loading" @click="inspectShift(current, true)">{{$ui("Tutup shift")}}</VBtn>
                    <VBtn prepend-icon="ri-exchange-line" :disabled="loading" @click="inspectShift(current, true, true)">{{$ui("Ganti shift")}}</VBtn>
                </div>
            </VCardText>
            <VDivider />
            <VCardText v-if="current.summary?.sales" class="shift-sales"><p class="text-overline">{{$ui("Penjualan selama shift")}}</p><h3 class="text-h4 mb-4">{{ money(current.summary.sales.income_minor) }}</h3><VRow><VCol v-for="method in ['cash','qris_static','transfer']" :key="method" cols="12" sm="4"><p class="text-body-2 text-medium-emphasis">{{ methodName(method) }}</p><strong>{{ money(current.summary.sales.methods[method]?.in_minor ?? 0) }}</strong></VCol></VRow><div class="d-flex flex-wrap ga-6 mt-5 text-body-2"><span>{{$ui("Pengembalian:")}} {{ money(current.summary.sales.expense_minor) }}</span><strong>{{$ui("Penjualan bersih:")}} {{ money(current.summary.sales.net_minor) }}</strong></div></VCardText>
            <VDivider />
            <VCardText><VRow>
                <VCol v-for="[label, value] in [
                    ['Saldo awal', current.summary?.opening_minor],
                    ['Kas masuk', current.summary?.methods.cash.in_minor],
                    ['Kas keluar', current.summary?.methods.cash.out_minor],
                    ['Kas yang diharapkan', current.summary?.expected_cash_minor],
                ]" :key="String(label)" cols="12" sm="6" lg="3">
                    <p class="text-body-2 text-medium-emphasis mb-1">{{ label }}</p>
                    <h3 class="text-h5">{{ money(Number(value ?? 0)) }}</h3>
                </VCol>
            </VRow></VCardText>
        </VCard>
        <VAlert v-else-if="!loading && !error" :type="canOpen ? 'info' : 'warning'" variant="tonal" class="mb-6">
            {{ canOpen ? $ui('Belum ada shift aktif. Masukkan saldo awal untuk memulai shift.') : $ui('Langganan belum aktif untuk membuka shift. Riwayat tetap dapat dilihat.') }}
        </VAlert>
        <VCard>
            <VCardTitle>{{$ui("Riwayat shift")}}</VCardTitle>
            <VCardSubtitle class="pb-5">{{$ui("Waktu toko ·")}} {{ timezone }}</VCardSubtitle>
            <VTable v-if="history.length" class="d-none d-md-block">
                <thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th><th scope="col">{{$ui("Shift")}}</th><th scope="col">{{$ui("Kasir")}}</th><th scope="col">{{$ui("Dibuka")}}</th><th scope="col">{{$ui("Status")}}</th><th scope="col">{{$ui("Selisih kas")}}</th><th scope="col" class="text-end">{{$ui("Aksi")}}</th></tr></thead>
                <tbody><tr v-for="(shift, rowIndex) in history" :key="shift.id"><td class="row-number">{{ $number((page - 1) * pageSize + rowIndex + 1) }}</td>
                    <td class="font-weight-medium">{{ shift.name }}</td><td>{{ shift.cashier_name }}</td><td>{{ time(shift.opened_at) }}</td>
                    <td><VChip :color="shift.closed_at ? 'secondary' : 'success'" size="small" label>{{ shift.closed_at ? $ui('Ditutup') : $ui('Aktif') }}</VChip></td>
                    <td :class="{ 'text-error': shift.difference_minor !== null && shift.difference_minor < 0 }">{{ shift.difference_minor === null ? '—' : money(shift.difference_minor) }}</td>
                    <td class="text-end text-no-wrap">
                        <VBtn icon="ri-file-list-3-line" variant="text" color="secondary" size="small" :aria-label="$ui('Lihat shift')" :disabled="loading" @click="inspectShift(shift)" />
                        <VBtn v-if="shift.can_close" icon="ri-stop-circle-line" variant="text" color="secondary" size="small" :aria-label="$ui('Tutup shift')" :disabled="loading" @click="inspectShift(shift, true)" />
                    </td>
                </tr></tbody>
            </VTable>
            <VExpansionPanels v-if="history.length" variant="accordion" class="d-md-none">
                <VExpansionPanel v-for="(shift, rowIndex) in history" :key="shift.id" :value="shift.id" elevation="0">
                    <VExpansionPanelTitle><span class="row-number mr-3">{{ $number((page - 1) * pageSize + rowIndex + 1) }}.</span><span class="mr-3">{{ shift.name }}</span><VChip :color="shift.closed_at ? 'secondary' : 'success'" size="small" label>{{ shift.closed_at ? $ui('Ditutup') : $ui('Aktif') }}</VChip></VExpansionPanelTitle>
                    <VExpansionPanelText>
                        <dl class="record-details"><dt>{{$ui("Kasir")}}</dt><dd>{{ shift.cashier_name }}</dd><dt>{{$ui("Dibuka")}}</dt><dd>{{ time(shift.opened_at) }}</dd><dt>{{$ui("Selisih kas")}}</dt><dd>{{ shift.difference_minor === null ? '—' : money(shift.difference_minor) }}</dd></dl>
                        <div class="d-flex flex-wrap ga-3 mt-4"><VBtn variant="tonal" size="small" :disabled="loading" @click="inspectShift(shift)">{{$ui("Lihat shift")}}</VBtn><VBtn v-if="shift.can_close" variant="text" color="secondary" size="small" :disabled="loading" @click="inspectShift(shift, true)">{{$ui("Tutup shift")}}</VBtn></div>
                    </VExpansionPanelText>
                </VExpansionPanel>
            </VExpansionPanels>
            <p v-if="!loading && !history.length" class="list-empty" role="status">{{$ui("Belum ada riwayat shift.")}}</p>
            <ListPagination :page-size="pageSize" @update:page-size="pageSize = $event; load()" :model-value="page" :length="lastPage" :disabled="loading" @update:model-value="load" />
        </VCard>
    </template>

    <template v-if="mode === 'cashflow' && base">
        <VRow v-if="totals" class="mb-2">
            <VCol v-for="[label, value, color] in [
                ['Pemasukan', totals.income_minor, 'success'], ['Pengeluaran', totals.expense_minor, 'error'],
                ['Saldo bersih', totals.net_minor, 'primary'],
            ]" :key="String(label)" cols="12" md="4">
                <VCard><VCardText><p class="text-body-2 text-medium-emphasis mb-2">{{ label }}</p><h2 class="text-h5" :class="'text-' + color">{{ money(Number(value)) }}</h2></VCardText></VCard>
            </VCol>
        </VRow>
        <VCard>
            <VCardText>
                <form class="list-toolbar" role="search" @submit.prevent="load()">
                    <VTextField v-model="day" :label="$ui('Tanggal toko')" type="date" class="cash-date-filter" :hint="timezone" persistent-hint />
                    <div class="list-search"><VTextField v-model="search" :label="$ui('Cari catatan')" prepend-inner-icon="ri-search-line" maxlength="150" /></div>
                </form>
            </VCardText>
            <VDivider />
            <VTable v-if="entries.length" class="d-none d-md-block">
                <thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th><th scope="col">{{$ui("Catatan")}}</th><th scope="col">{{$ui("Waktu")}}</th><th scope="col">{{$ui("Metode")}}</th><th scope="col">{{$ui("Nominal")}}</th><th scope="col">{{$ui("Status")}}</th><th scope="col" class="text-end">{{$ui("Aksi")}}</th></tr></thead>
                <tbody><tr v-for="(entry, rowIndex) in entries" :key="entry.id"><td class="row-number">{{ $number((page - 1) * pageSize + rowIndex + 1) }}</td>
                    <td><button type="button" class="record-link text-start" @click="inspectEntry(entry)">{{ entry.title }}</button><div class="text-body-2 text-medium-emphasis">{{ categoryName(entry.category) }} · {{ entry.shift_name ?? $ui('Di luar shift') }}</div></td>
                    <td class="text-no-wrap">{{ time(entry.occurred_at) }}</td><td>{{ methodName(entry.method) }}</td>
                    <td class="text-no-wrap" :class="entry.direction === 'in' ? 'text-success' : 'text-error'">{{ entry.direction === 'in' ? '+' : '−' }}{{ money(entry.amount_minor) }}</td>
                    <td><VChip :color="entry.voided_at ? 'secondary' : 'success'" size="small" label>{{ entry.voided_at ? $ui('Dibatalkan') : $ui('Tercatat') }}</VChip></td>
                    <td class="text-end text-no-wrap">
                        <span v-if="!entry.can_edit">-</span><VBtn v-if="entry.can_edit" icon="ri-edit-box-line" variant="text" color="secondary" size="small" :aria-label="$ui('Koreksi catatan')" @click="openEntry(entry)" />
                        <VBtn v-if="entry.can_edit" icon="ri-close-circle-line" variant="text" color="error" size="small" :aria-label="$ui('Batalkan catatan')" @click="inspectEntry(entry, true)" />
                    </td>
                </tr></tbody>
            </VTable>
            <VExpansionPanels v-if="entries.length" :key="day" variant="accordion" class="d-md-none">
                <VExpansionPanel v-for="(entry, rowIndex) in entries" :key="entry.id" :value="entry.id" elevation="0">
                    <VExpansionPanelTitle><span class="row-number mr-3">{{ $number((page - 1) * pageSize + rowIndex + 1) }}.</span><div><div class="font-weight-medium">{{ entry.title }}</div><div class="text-body-2 mt-1" :class="entry.direction === 'in' ? 'text-success' : 'text-error'">{{ entry.direction === 'in' ? '+' : '−' }}{{ money(entry.amount_minor) }}</div></div></VExpansionPanelTitle>
                    <VExpansionPanelText>
                        <dl class="record-details"><dt>{{$ui("Waktu")}}</dt><dd>{{ time(entry.occurred_at) }}</dd><dt>{{$ui("Metode")}}</dt><dd>{{ methodName(entry.method) }}</dd><dt>{{$ui("Status")}}</dt><dd>{{ entry.voided_at ? $ui('Dibatalkan') : $ui('Tercatat') }}</dd><dt>{{$ui("Shift")}}</dt><dd>{{ entry.shift_name ?? $ui('Di luar shift') }}</dd></dl>
                        <div class="d-flex flex-wrap ga-2 mt-4"><VBtn variant="tonal" size="small" color="secondary" @click="inspectEntry(entry)">{{$ui("Detail")}}</VBtn><VBtn v-if="entry.can_edit" variant="tonal" size="small" @click="openEntry(entry)">{{$ui("Koreksi catatan")}}</VBtn><VBtn v-if="entry.can_edit" variant="text" size="small" color="error" @click="inspectEntry(entry, true)">{{$ui("Batalkan catatan")}}</VBtn></div>
                    </VExpansionPanelText>
                </VExpansionPanel>
            </VExpansionPanels>
            <p v-if="!loading && !entries.length" class="list-empty" role="status">{{$ui("Belum ada catatan pada tanggal ini.")}}</p>
            <ListPagination :page-size="pageSize" @update:page-size="pageSize = $event; load()" :model-value="page" :length="lastPage" :disabled="loading" @update:model-value="load" />
        </VCard>
    </template>

    <FormDialog v-model="isDialogOpen" :title="dialogTitle" :busy="saving" :width="680">
        <VAlert v-if="dialogError" type="error" variant="tonal" class="mb-6" role="alert">{{ dialogError }}</VAlert>
        <form v-if="dialog === 'open'" @submit.prevent="submit">
            <VRow>
                <VCol cols="12"><VTextField v-model="shiftForm.name" :label="$ui('Nama shift')" maxlength="80" required :disabled="saving" /></VCol>
                <VCol cols="12"><NumberInput :precision="2" v-model="shiftForm.opening_amount" :label="$ui('Saldo awal tunai')" prefix="Rp"  required :disabled="saving" /></VCol>
                <VCol cols="12" class="dialog-actions"><VBtn type="submit" :loading="saving">{{$ui("Buka shift")}}</VBtn><VBtn variant="tonal" color="secondary" :disabled="saving" @click="dialog = null">{{$ui("Batal")}}</VBtn></VCol>
            </VRow>
        </form>
        <form v-else-if="dialog === 'close' && selectedShift" @submit.prevent="submit">
            <p class="text-body-1 mb-6">{{ selectedShift.name }} · {{ selectedShift.cashier_name }}</p>
            <VAlert color="primary" variant="tonal" class="mb-6">{{$ui("Kas yang diharapkan")}} <strong>{{ money(selectedShift.summary?.expected_cash_minor) }}</strong></VAlert>
            <VRow>
                <VCol cols="12"><NumberInput :precision="2" v-model="closeForm.actual_amount" :label="$ui('Kas fisik yang dihitung')" prefix="Rp"  required :disabled="saving" /></VCol>
                <VCol cols="12"><VTextarea v-model="closeForm.notes" :label="$ui('Catatan penutupan (opsional)')" rows="2" maxlength="2000" :disabled="saving" /></VCol>
                <VCol v-if="selectedShift.can_rollover" cols="12"><TitleSwitch v-model="closeForm.rollover" :title="$ui('Mulai shift berikutnya')" :disabled="saving" /></VCol>
                <template v-if="closeForm.rollover">
                    <VCol cols="12" sm="6"><VTextField v-model="closeForm.next_name" :label="$ui('Nama shift berikutnya')" required maxlength="80" :disabled="saving" /></VCol>
                    <VCol cols="12" sm="6"><NumberInput :precision="2" v-model="closeForm.next_opening" :label="$ui('Saldo awal shift berikutnya')" prefix="Rp"  required :disabled="saving" /></VCol>
                </template>
                <VCol cols="12" class="dialog-actions"><VBtn type="submit" :loading="saving">{{ closeForm.rollover ? $ui('Ganti shift') : $ui('Tutup shift') }}</VBtn><VBtn variant="tonal" color="secondary" :disabled="saving" @click="dialog = null">{{$ui("Batal")}}</VBtn></VCol>
            </VRow>
        </form>
        <form v-else-if="dialog === 'entry'" @submit.prevent="submit">
            <VRow>
                <VCol cols="12"><VTextField v-model="entryForm.title" :label="$ui('Judul catatan')" required maxlength="150" :disabled="saving" /></VCol>
                <VCol cols="12" sm="6"><VSelect v-model="entryForm.direction" :label="$ui('Jenis')" :items="$uiOptions([{ title: 'Pemasukan', value: 'in' }, { title: 'Pengeluaran', value: 'out' }])" :disabled="saving" /></VCol>
                <VCol cols="12" sm="6"><NumberInput :precision="2" v-model="entryForm.amount" :label="$ui('Nominal')" prefix="Rp"  required :disabled="saving" /></VCol>
                <VCol cols="12" sm="6"><VSelect v-model="entryForm.method" :label="$ui('Metode')" :items="$uiOptions(methods)" :disabled="saving" /></VCol>
                <VCol cols="12" sm="6"><VSelect v-model="entryForm.category" :label="$ui('Kategori')" :items="$uiOptions(categories)" :disabled="saving" /></VCol>
                <VCol cols="12"><VSelect v-model="entryForm.shift_id" :label="$ui('Perhitungan shift')" :items="$uiOptions([{ title: 'Di luar shift', value: null }, ...activeShifts.map(shift => ({ title: shift.name + ' · ' + shift.cashier_name, value: shift.id }))])" :hint="$ui('Pilih shift jika kas ini masuk perhitungan closing.')" persistent-hint :disabled="saving" /></VCol>
                <VCol cols="12"><VTextField v-model="entryForm.occurred_at" :label="$ui(('Waktu · ' + timezone))" type="datetime-local" required :disabled="saving" /></VCol>
                <VCol cols="12"><VTextarea v-model="entryForm.notes" :label="$ui('Catatan tambahan (opsional)')" rows="2" maxlength="2000" :disabled="saving" /></VCol>
                <VCol v-if="selectedEntry" cols="12"><VTextField v-model="entryForm.reason" :label="$ui('Alasan koreksi')" required maxlength="255" :disabled="saving" /></VCol>
                <VCol cols="12" class="dialog-actions"><VBtn type="submit" :loading="saving">{{$ui("Simpan")}}</VBtn><VBtn variant="tonal" color="secondary" :disabled="saving" @click="dialog = null">{{$ui("Batal")}}</VBtn></VCol>
            </VRow>
        </form>
        <form v-else-if="dialog === 'void'" @submit.prevent="submit">
            <p class="text-body-1 mb-6">{{ selectedEntry?.title }} · {{ money(selectedEntry?.amount_minor) }}</p>
            <VTextarea v-model="reason" :label="$ui('Alasan pembatalan')" required maxlength="255" rows="2" class="mb-6" :disabled="saving" />
            <div class="dialog-actions"><VBtn type="submit" color="error" :loading="saving">{{$ui("Batalkan catatan")}}</VBtn><VBtn variant="tonal" color="secondary" :disabled="saving" @click="dialog = null">{{$ui("Kembali")}}</VBtn></div>
        </form>
        <template v-else-if="dialog === 'shift-detail' && selectedShift">
            <dl class="record-details mb-6">
                <dt>{{$ui("Shift")}}</dt><dd>{{ selectedShift.name }}</dd><dt>{{$ui("Kasir")}}</dt><dd>{{ selectedShift.cashier_name }}</dd>
                <dt>{{$ui("Dibuka")}}</dt><dd>{{ time(selectedShift.opened_at) }}</dd><dt>{{$ui("Ditutup")}}</dt><dd>{{ time(selectedShift.closed_at) }}</dd>
                <dt>{{$ui("Saldo awal")}}</dt><dd>{{ money(selectedShift.opening_minor) }}</dd>
                <dt>{{$ui("Kas yang diharapkan")}}</dt><dd>{{ money(selectedShift.summary?.expected_cash_minor) }}</dd>
                <dt>{{$ui("Kas fisik")}}</dt><dd>{{ selectedShift.actual_minor === null ? '—' : money(selectedShift.actual_minor) }}</dd>
                <dt>{{$ui("Selisih")}}</dt><dd>{{ selectedShift.difference_minor === null ? '—' : money(selectedShift.difference_minor) }}</dd>
                <dt>{{$ui("Ditutup oleh")}}</dt><dd>{{ selectedShift.closed_by_name ?? '—' }}</dd>
                <dt>{{$ui("Catatan")}}</dt><dd>{{ selectedShift.notes || '—' }}</dd>
                <template v-if="selectedShift.next_shift_id"><dt>{{$ui("Shift berikutnya")}}</dt><dd>#{{ selectedShift.next_shift_id }}</dd></template>
            </dl>
            <VTable v-if="selectedShift.summary" density="compact">
                <thead><tr><th scope="col">{{$ui("Metode")}}</th><th scope="col">{{$ui("Masuk")}}</th><th scope="col">{{$ui("Keluar")}}</th></tr></thead>
                <tbody><tr v-for="method in methods" :key="method.value"><td>{{ method.title }}</td><td>{{ money(selectedShift.summary.methods[method.value].in_minor) }}</td><td>{{ money(selectedShift.summary.methods[method.value].out_minor) }}</td></tr></tbody>
            </VTable>
        </template>
        <template v-else-if="dialog === 'entry-detail' && selectedEntry">
            <dl class="record-details">
                <dt>{{$ui("Catatan")}}</dt><dd>{{ selectedEntry.title }}</dd><dt>{{$ui("Jenis")}}</dt><dd>{{ selectedEntry.direction === 'in' ? $ui('Pemasukan') : $ui('Pengeluaran') }}</dd>
                <dt>{{$ui("Nominal")}}</dt><dd>{{ money(selectedEntry.amount_minor) }}</dd><dt>{{$ui("Metode")}}</dt><dd>{{ methodName(selectedEntry.method) }}</dd>
                <dt>{{$ui("Kategori")}}</dt><dd>{{ categoryName(selectedEntry.category) }}</dd><dt>{{$ui("Shift")}}</dt><dd>{{ selectedEntry.shift_name ?? $ui('Di luar shift') }}</dd>
                <dt>{{$ui("Waktu")}}</dt><dd>{{ time(selectedEntry.occurred_at) }}</dd><dt>{{$ui("Dicatat oleh")}}</dt><dd>{{ selectedEntry.user_name }}</dd>
                <dt>{{$ui("Catatan tambahan")}}</dt><dd>{{ selectedEntry.notes || '—' }}</dd>
                <template v-if="selectedEntry.replaces_id"><dt>{{$ui("Mengoreksi catatan")}}</dt><dd>#{{ selectedEntry.replaces_id }}</dd></template>
                <template v-if="selectedEntry.voided_at"><dt>{{$ui("Dibatalkan")}}</dt><dd>{{ time(selectedEntry.voided_at) }}</dd><dt>{{$ui("Oleh")}}</dt><dd>{{ selectedEntry.voided_by_name }}</dd><dt>{{$ui("Alasan")}}</dt><dd>{{ selectedEntry.void_reason }}</dd></template>
            </dl>
        </template>
    </FormDialog>
</template>
