<script setup lang="ts">
import { apiFetch } from './http';

import { useLiveFilters } from './useLiveFilters';
import { onMounted, ref } from 'vue';
import FormDialog from './materialize/FormDialog.vue';
import ListPagination from './ListPagination.vue';
import { saleMoney, saleRequestKey } from './salesApi';
const pageSize = ref(10);

type Entry = { id: number; source: 'manual' | 'subscription' | 'referral' | 'subscription_refund'; title: string; direction: 'in' | 'out'; method: string; category: string;
    amount_minor: number; occurred_at: string; actor_name: string; notes: string | null; reference: string | null; tenant_name: string | null; is_demo: boolean;
    voided_at: string | null; void_reason: string | null; voided_by_name: string | null; replaces_id: number | null };
const entries = ref<Entry[]>([]), date = ref(''), shownDate = ref(''), search = ref(''), timezone = ref('Asia/Jakarta');
const shownDemo = ref(false), demoActor = ref(false), page = ref(1), last = ref(1);
async function download(){error.value='';try{const r=await apiFetch('/api/v1/platform/cashflow?'+new URLSearchParams({export:'1',date:date.value,search:search.value,include_demo:'0'}));if(!r.ok)throw Error('Ekspor gagal.');const a=document.createElement('a');a.href=URL.createObjectURL(await r.blob());a.download='cashflow-'+date.value+'.csv';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),1000)}catch(e){error.value=(e as Error).message}}
const totals = ref({ income_minor: 0, expense_minor: 0, net_minor: 0 });
const loading = ref(false), busy = ref(false), error = ref(''), formError = ref(''), success = ref('');
const dialog = ref(''), selected = ref<Entry>(), previous = ref<Entry | null>(null), next = ref<Entry | null>(null), localNow = ref('');
const blank = () => ({ title: '', amount: '', direction: 'out', method: 'transfer', category: 'other', occurred_at: localNow.value, notes: '', reason: '' });
const form = ref(blank());
const categories = [{ title: 'Modal / pendanaan', value: 'capital' }, { title: 'Hosting / infrastruktur', value: 'hosting' }, { title: 'API AI', value: 'ai_api' }, { title: 'Gaji', value: 'payroll' }, { title: 'Pemasaran', value: 'marketing' }, { title: 'Operasional kantor', value: 'office' }, { title: 'Pajak', value: 'tax' }, { title: 'Lainnya', value: 'other' }];
const methods = [{ title: 'Transfer', value: 'transfer' }, { title: 'Tunai', value: 'cash' }];
const parseDate = (value: string) => new Date(value.includes('T') ? value : value.replace(' ', 'T') + 'Z');
const displayDate = (value: string) => parseDate(value).toLocaleString('id-ID', { timeZone: timezone.value, dateStyle: 'medium', timeStyle: 'short' });
function local(value: string) {
    const parts = new Intl.DateTimeFormat('en-CA', { timeZone: timezone.value, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(parseDate(value));
    const part = (key: string) => parts.find(p => p.type === key)?.value;
    return `${part('year')}-${part('month')}-${part('day')}T${part('hour')}:${part('minute')}`;
}
async function request(path: string, method = 'GET', body?: object) {
    const response = await apiFetch('/api/v1/platform/cashflow' + path, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' }, body: body ? JSON.stringify(body) : undefined });
    const data = await response.json();
    if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Permintaan gagal. Coba lagi.');
    return data;
}
let version = 0, signature = '', requestKey = '';
async function load(target = 1) {
    const current = ++version; loading.value = true; error.value = '';
    try {
        const params = new URLSearchParams({ per_page: String(pageSize.value), page: String(target), include_demo: '0', search: search.value });
        if (date.value) params.set('date', date.value);
        const data = await request('?' + params);
        if (current !== version) return;
        entries.value = data.entries.data; page.value = data.entries.current_page; last.value = data.entries.last_page; totals.value = data.totals;
        date.value = shownDate.value = data.date; timezone.value = data.timezone; localNow.value = data.local_now; demoActor.value = data.demo_actor; shownDemo.value = data.include_demo;
    } catch (e) { if (current === version) error.value = (e as Error).message; }
    finally { if (current === version) loading.value = false; }
}
function open(kind: string, row?: Entry) {
    selected.value = row; signature = ''; formError.value = ''; previous.value = next.value = null;
    form.value = row ? { title: row.title, amount: (row.amount_minor / 100).toFixed(2), direction: row.direction, method: row.method, category: row.category, occurred_at: local(row.occurred_at), notes: row.notes ?? '', reason: '' } : blank();
    dialog.value = kind;
}
async function inspect(row: Entry) {
    open('detail', row);
    if (row.source !== 'manual') return;
    busy.value = true;
    try { const data = await request('/entries/' + row.id); selected.value = data.entry; previous.value = data.previous; next.value = data.next; }
    catch (e) { formError.value = (e as Error).message; }
    finally { busy.value = false; }
}
async function save() {
    if (busy.value) return; busy.value = true; formError.value = ''; success.value = '';
    const payload = dialog.value === 'void' ? { reason: form.value.reason } : { ...form.value };
    const current = JSON.stringify([dialog.value, selected.value?.id, payload]);
    if (current !== signature) { signature = current; requestKey = saleRequestKey(); }
    try {
        const path = dialog.value === 'void' ? '/entries/' + selected.value!.id + '/void' : '/entries' + (selected.value ? '/' + selected.value.id : '');
        const data = await request(path, dialog.value === 'correct' ? 'PUT' : 'POST', { ...payload, request_key: requestKey });
        if (dialog.value !== 'void') date.value = form.value.occurred_at.split('T')[0];
        
        dialog.value = ''; success.value = 'Catatan tersimpan. Riwayat perubahan dipertahankan.'; await load();
    } catch (e) { formError.value = (e as Error).message; }
    finally { busy.value = false; }
}
onMounted(() => void load());

useLiveFilters([search, date], () => load());
</script>
<template>
    <div class="page-heading"><div><h1 class="text-h4">{{$ui("Cashflow platform")}}</h1><p class="text-body-2 text-medium-emphasis mt-1">{{$ui("Arus kas harian Super Admin, terpisah dari kas toko.")}}</p></div><div class="d-flex flex-wrap ga-3"><VBtn variant="tonal" prepend-icon="ri-download-line" @click="download">{{$ui("Ekspor CSV")}}</VBtn><VBtn prepend-icon="ri-add-line" :disabled="loading || busy" @click="open('new')">{{$ui("Catat cashflow")}}</VBtn></div></div>
    <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert><VAlert v-if="success" type="success" variant="tonal" class="mb-6" role="status">{{ success }}</VAlert>
    <VCard class="mb-6"><VCardText><form @submit.prevent="load()"><VRow align="center"><VCol cols="12" sm="4"><VTextField v-model="date" :label="$ui('Tanggal')" type="date" :disabled="loading" /></VCol><VCol cols="12" sm="5"><VTextField v-model="search" :label="$ui('Cari catatan, toko, atau referensi')" maxlength="150" :disabled="loading" /></VCol></VRow><p class="text-body-2 text-medium-emphasis mb-0">{{$ui("Ringkasan menghitung semua catatan aktif pada tanggal terpilih. Pencarian hanya menyaring daftar.")}}</p></form></VCardText><VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memuat cashflow platform')" /></VCard>
    <VAlert v-if="shownDemo" type="warning" variant="tonal" class="mb-6">{{$ui("Tampilan ini mencakup data demo.")}}</VAlert>
    <p class="text-body-2 text-medium-emphasis mb-4">{{ shownDate }} · {{ timezone }}{{$ui(". Pembayaran langganan otomatis berasal dari riwayat verifikasi dan tidak perlu dicatat ulang.")}}</p>
    <VRow class="mb-2"><VCol v-for="[label, amount] in [['Pemasukan', totals.income_minor], ['Pengeluaran', totals.expense_minor], ['Arus bersih', totals.net_minor]]" :key="String(label)" cols="12" md="4"><VCard><VCardText><p class="text-body-2 mb-2">{{ label }}</p><h2 class="text-h5">{{ saleMoney(Number(amount)) }}</h2></VCardText></VCard></VCol></VRow>
    <VCard><VCardTitle>{{$ui("Transaksi harian")}}</VCardTitle><VTable class="d-none d-md-block"><thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th><th scope="col">{{$ui("Catatan / sumber")}}</th><th scope="col">{{$ui("Waktu")}}</th><th scope="col">{{$ui("Nominal")}}</th><th scope="col">{{$ui("Status")}}</th><th scope="col" class="text-end">{{$ui("Aksi")}}</th></tr></thead><tbody><tr v-for="(row, index) in entries" :key="row.source + row.id"><td>{{ (page - 1) * pageSize + index + 1 }}</td><td><p>{{ row.title }}</p><small>{{ row.source === 'manual' ? $ui('Manual') : row.source === 'referral' ? $ui('Komisi referral') : row.source === 'subscription_refund' ? $ui('Refund langganan') : row.tenant_name }}{{ row.is_demo ? $ui(' · Demo') : '' }}</small></td><td>{{ displayDate(row.occurred_at) }}</td><td class="text-no-wrap" :class="row.direction === 'in' ? 'text-success' : 'text-error'">{{ row.direction === 'in' ? '+' : '−' }}{{ saleMoney(row.amount_minor) }}</td><td><VChip :color="row.voided_at ? 'secondary' : 'success'" size="small" label>{{ row.voided_at ? $ui('Dibatalkan / dikoreksi') : $ui('Aktif') }}</VChip></td><td class="text-end text-no-wrap"><VBtn icon="ri-file-list-3-line" :aria-label="$ui('Detail catatan')" variant="text" color="secondary" :disabled="busy" @click="inspect(row)" /><template v-if="row.source === 'manual' && !row.voided_at"><VBtn icon="ri-edit-line" :aria-label="$ui('Koreksi catatan')" variant="text" color="secondary" :disabled="busy" @click="open('correct', row)" /><VBtn icon="ri-close-circle-line" :aria-label="$ui('Batalkan catatan')" variant="text" color="error" :disabled="busy" @click="open('void', row)" /></template></td></tr></tbody></VTable>
        <VExpansionPanels variant="accordion" class="d-md-none"><VExpansionPanel v-for="(row, index) in entries" :key="row.source + row.id"><VExpansionPanelTitle><span class="row-number mr-3">{{ (page - 1) * pageSize + index + 1 }}.</span><span>{{ row.title }} · {{ row.voided_at ? $ui('Dibatalkan / dikoreksi') : $ui('Aktif') }}</span></VExpansionPanelTitle><VExpansionPanelText><dl class="record-details"><dt>{{$ui("Nominal")}}</dt><dd>{{ row.direction === 'in' ? '+' : '−' }}{{ saleMoney(row.amount_minor) }}</dd><dt>{{$ui("Waktu")}}</dt><dd>{{ displayDate(row.occurred_at) }}</dd><dt>{{$ui("Sumber")}}</dt><dd>{{ row.source === 'manual' ? $ui('Manual') : $ui('Langganan · ') + row.tenant_name }}</dd></dl><div class="dialog-actions mt-4"><VBtn variant="tonal" size="small" :disabled="busy" @click="inspect(row)">{{$ui("Detail catatan")}}</VBtn><template v-if="row.source === 'manual' && !row.voided_at"><VBtn variant="text" size="small" :disabled="busy" @click="open('correct', row)">{{$ui("Koreksi catatan")}}</VBtn><VBtn variant="text" color="error" size="small" :disabled="busy" @click="open('void', row)">{{$ui("Batalkan catatan")}}</VBtn></template></div></VExpansionPanelText></VExpansionPanel></VExpansionPanels><p v-if="!loading && !entries.length" class="list-empty">{{$ui("Belum ada catatan untuk filter ini.")}}</p><ListPagination :page-size="pageSize" @update:page-size="pageSize = $event; load()" :model-value="page" :length="last" :disabled="loading" @update:model-value="load" />
    </VCard>
    <FormDialog modern :model-value="!!dialog" :title="$ui((dialog === 'new' ? 'Catat cashflow platform' : dialog === 'correct' ? 'Koreksi cashflow platform' : dialog === 'void' ? 'Batalkan catatan platform' : 'Detail dan riwayat catatan'))" :busy="busy" :width="700" @update:model-value="!$event && (dialog = '')">
        <VAlert v-if="formError" type="error" variant="tonal" class="mb-5" role="alert">{{ formError }}</VAlert>
        <form v-if="dialog !== 'detail'" class="d-flex flex-column ga-4" @submit.prevent="save"><VAlert v-if="demoActor && dialog === 'new'" type="info" variant="tonal" class="mb-5">{{$ui("Anda memakai akun demo. Catatan baru dipisahkan dari laporan utama.")}}</VAlert><template v-if="dialog !== 'void'"><VRow><VCol cols="12"><VTextField v-model="form.title" :label="$ui('Judul catatan')" maxlength="150" required /></VCol><VCol cols="12" sm="6"><VSelect v-model="form.direction" :label="$ui('Jenis')" :items="$uiOptions([{ title: 'Pemasukan', value: 'in' }, { title: 'Pengeluaran', value: 'out' }])" /></VCol><VCol cols="12" sm="6"><NumberInput :precision="2" v-model="form.amount" :label="$ui('Nominal (Rp)')"  min="0.01" max="9999999999.99" step="0.01" required /></VCol><VCol cols="12" sm="6"><VSelect v-model="form.method" :label="$ui('Metode')" :items="$uiOptions(methods)" /></VCol><VCol cols="12" sm="6"><VSelect v-model="form.category" :label="$ui('Kategori')" :items="$uiOptions(categories)" /></VCol><VCol cols="12"><VTextField v-model="form.occurred_at" :label="$ui(('Waktu transaksi (' + timezone + ')'))" type="datetime-local" required /></VCol><VCol cols="12"><VTextarea v-model="form.notes" :label="$ui('Catatan tambahan')" maxlength="1000" rows="2" /></VCol></VRow></template><p v-else class="mb-5">{{$ui("Batalkan")}} {{ selected?.title }}{{$ui("? Riwayatnya tetap disimpan dan nominalnya tidak lagi masuk ringkasan.")}}</p><VTextarea v-if="dialog === 'correct' || dialog === 'void'" v-model="form.reason" :label="$ui('Alasan perubahan')" maxlength="255" rows="2" required /><div class="dialog-actions mt-5"><VBtn type="submit" :loading="busy">{{ dialog === 'void' ? $ui('Batalkan catatan') : $ui('Simpan catatan') }}</VBtn><VBtn variant="tonal" color="secondary" :disabled="busy" @click="dialog = ''">{{$ui("Batal")}}</VBtn></div></form>
        <template v-else-if="selected"><VAlert v-if="selected.source === 'subscription_refund'" type="info" variant="tonal" class="mb-5">{{$ui("Refund berasal dari pembalikan pembayaran langganan dan tidak dapat diubah melalui cashflow manual.")}}</VAlert><VAlert v-if="selected.source === 'referral'" type="info" variant="tonal" class="mb-5">{{$ui("Pengeluaran ini berasal dari pencatatan pembayaran komisi referral dan tidak dapat diubah sebagai catatan manual.")}}</VAlert><VAlert v-if="selected.source === 'subscription'" type="info" variant="tonal" class="mb-5">{{$ui("Pemasukan ini berasal dari verifikasi langganan. Data sumber tidak dapat diubah melalui cashflow manual.")}}</VAlert><VSheet v-for="part in [{ label: 'Catatan sebelumnya', row: previous }, { label: 'Catatan dipilih', row: selected }, { label: 'Catatan pengganti', row: next }]" v-show="part.row" :key="part.label" border rounded class="pa-4 mb-4"><template v-if="part.row"><h3 class="text-h6 mb-3">{{ part.label }} · #{{ part.row.id }}</h3><dl class="record-details"><dt>{{$ui("Judul")}}</dt><dd>{{ part.row.title }}</dd><dt>{{$ui("Nominal")}}</dt><dd>{{ part.row.direction === 'in' ? '+' : '−' }}{{ saleMoney(part.row.amount_minor) }}</dd><dt>{{$ui("Petugas")}}</dt><dd>{{ part.row.actor_name }}</dd><dt>{{$ui("Waktu")}}</dt><dd>{{ displayDate(part.row.occurred_at) }}</dd><dt>{{$ui("Metode")}}</dt><dd>{{ methods.find(m => m.value === part.row?.method)?.title ?? $ui('Verifikasi manual') }}</dd><dt>{{$ui("Kategori")}}</dt><dd>{{ categories.find(c => c.value === part.row?.category)?.title ?? $ui('Langganan') }}</dd><dt>{{$ui("Catatan")}}</dt><dd>{{ part.row.notes ?? '—' }}</dd><template v-if="part.row.reference"><dt>{{$ui("Referensi")}}</dt><dd>{{ part.row.reference }}</dd></template><template v-if="part.row.voided_at"><dt>{{$ui("Dibatalkan oleh")}}</dt><dd>{{ part.row.voided_by_name }}</dd><dt>{{$ui("Waktu pembatalan")}}</dt><dd>{{ displayDate(part.row.voided_at) }}</dd><dt>{{$ui("Alasan")}}</dt><dd>{{ part.row.void_reason }}</dd></template></dl><VBtn v-if="part.row.id !== selected.id" variant="text" class="mt-3" :disabled="busy" @click="inspect(part.row)">{{$ui("Telusuri catatan")}}</VBtn></template></VSheet></template>
    </FormDialog>
</template>
