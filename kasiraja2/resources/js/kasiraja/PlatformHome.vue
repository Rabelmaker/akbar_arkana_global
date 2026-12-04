<script setup lang="ts">
import { useLiveFilters } from './useLiveFilters';

import { useArrayPagination } from './useArrayPagination';

import ListPagination from './ListPagination.vue';

import { computed, ref, watch } from 'vue';

import SubscriptionReversalDialog from './SubscriptionReversalDialog.vue';

import FormDialog from './materialize/FormDialog.vue';

import { saleMoney, saleRequestKey } from './salesApi';

const pageSize = ref(10);

type Plan = { id: number; name: string; price_minor: number; billing_days: number; user_limit: number; merchant_limit: number; product_limit: number; trial_days: number; staff_invitations: boolean; is_default: boolean; archived_at: string | null;features?:string;ai_daily_limit?:number;recommended?:boolean;code?:string;version?:number };

type Tenant = { id: number; name: string; owner_name: string; email: string; branch_count: number; status: string | null; ends_at: string | null; plan_name: string | null; subscription_plan_id: number | null };

type Audit = { id: number; reversal_id: number | null; kind: string; tenant_name: string | null; actor_name: string; amount_minor: number; reference: string | null; notes: string | null; created_at: string; before_snapshot: string | null; after_snapshot: string };

const props = defineProps<{ section: string }>();

const plans = ref<Plan[]>([]), tenants = ref<Tenant[]>([]), events = ref<Audit[]>([]);

const { listRows, listPage, listLast, listSize } = useArrayPagination(plans);

const page = ref(1), last = ref(1), search = ref('');

const loading = ref(false), busy = ref(false), error = ref(''), formError = ref(''), success = ref('');

const reversal = ref<number | null>(null);

const dialog = ref(''), selected = ref<Plan>(), tenant = ref<Tenant>(), detail = ref<Audit>();

const blank = () => ({ name: '', price: 0, billing_days: 30, user_limit: 5, merchant_limit: 3, product_limit: 250, trial_days: 14, staff_invitations: true, is_default: false, features:[] as string[], ai_daily_limit:0, recommended:false });

const form = ref(blank());

const payment = ref({ subscription_plan_id: 0, periods: 1, reference: '', notes: '', payment_verified: false });

let key = '';

const title = computed(() => ({ tenants: 'Langganan tenant', plans: 'Paket langganan', history: 'Riwayat dan audit' }[props.section] ?? 'Super Admin'));

const chosen = computed(() => plans.value.find(p => p.id === payment.value.subscription_plan_id));

const date = (value: string | null) => value ? new Date(value.includes('T') ? value : value.replace(' ', 'T') + 'Z').toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : 'Tanpa batas waktu';

const status = (row: Tenant) => !row.status ? 'Belum berlangganan' : row.ends_at && new Date(row.ends_at.replace(' ', 'T') + 'Z') <= new Date() ? 'Berakhir' : row.status === 'active' ? 'Aktif' : row.status === 'trial' ? 'Uji coba' : row.status;

const eventName = (kind: string) => ({ plan_saved: 'Paket disimpan', plan_archived: 'Paket diarsipkan', payment_verified: 'Pembayaran diverifikasi', payment_reversed: 'Pembayaran dibalik' }[kind] ?? kind);

function snapshot(value: string | null) {

    const labels: Record<string, string> = { name: 'Nama paket', plan_name: 'Paket', price_minor: 'Harga per periode', unit_price_minor: 'Harga per periode', billing_days: 'Hari per periode', periods: 'Jumlah periode', user_limit: 'Batas pengguna', merchant_limit: 'Batas toko', product_limit: 'Batas produk', trial_days: 'Hari uji coba', staff_invitations: 'Undangan staf', is_default: 'Paket default', archived_at: 'Diarsipkan', status: 'Status', ends_at: 'Berlaku hingga' };

    return Object.entries(JSON.parse(value ?? '{}') as Record<string, unknown>).filter(([key]) => labels[key]).map(([key, item]) => ({ label: labels[key], value: key.endsWith('_minor') ? saleMoney(Number(item)) : ['staff_invitations', 'is_default'].includes(key) ? (item ? 'Ya' : 'Tidak') : ['ends_at', 'archived_at'].includes(key) ? (item ? date(String(item)) : key === 'ends_at' ? 'Tanpa batas waktu' : 'Belum diarsipkan') : item === 'active' ? 'Aktif' : item === 'trial' ? 'Uji coba' : String(item) }));

}

async function request(path: string, method = 'GET', body?: object) {

    const response = await fetch('/api/v1/platform/' + path, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' }, body: body ? JSON.stringify(body) : undefined });

    const data = await response.json();

    if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Permintaan gagal. Coba lagi.');

    return data;

}

let version = 0;

async function load(target = 1) {

    const current = ++version; loading.value = true; error.value = '';

    try {

        const list: Plan[] = await request('plans');

        if (current !== version) return;

        plans.value = list.map(p => ({ ...p, staff_invitations: !!p.staff_invitations, is_default: !!p.is_default }));

        if (props.section !== 'plans') {

            const data = await request((props.section === 'history' ? 'subscription-history' : 'tenants') + '?per_page=' + pageSize.value + '&page=' + target + '&search=' + encodeURIComponent(search.value));

            if (current !== version) return;

            if (props.section === 'history') events.value = data.data; else tenants.value = data.data;

            page.value = data.current_page; last.value = data.last_page;

        }

    } catch (e) { if (current === version) error.value = (e as Error).message; }

    finally { if (current === version) loading.value = false; }

}

function edit(row?: Plan) { selected.value = row; form.value = row ? { ...row, price: row.price_minor / 100,features:JSON.parse(row.features??'[]') as string[],ai_daily_limit:row.ai_daily_limit??0,recommended:!!row.recommended } : blank(); formError.value = ''; dialog.value = 'plan'; }

function activate(row: Tenant) {

    tenant.value = row; key = saleRequestKey(); payment.value = { subscription_plan_id: plans.value.find(p => !p.archived_at && p.id === row.subscription_plan_id)?.id ?? plans.value.find(p => !p.archived_at)?.id ?? 0, periods: 1, reference: '', notes: '', payment_verified: false }; formError.value = ''; dialog.value = 'payment';

}

async function save() {

    if (busy.value) return; busy.value = true; formError.value = ''; success.value = '';

    try {

        if (dialog.value === 'plan') { const { price, ...fields } = form.value; await request('plans' + (selected.value ? '/' + selected.value.id : ''), selected.value ? 'PUT' : 'POST', { ...fields, price_minor: Math.round(Number(price) * 100) }); }

        else if (dialog.value === 'archive') await request('plans/' + selected.value!.id + '/archive', 'POST');

        else await request('tenants/' + tenant.value!.id + '/activate', 'POST', { ...payment.value, expected_price_minor: chosen.value?.price_minor, expected_billing_days: chosen.value?.billing_days, request_key: key });

        dialog.value = ''; success.value = 'Perubahan berhasil disimpan dan dicatat dalam audit.'; await load(page.value);

    } catch (e) { formError.value = (e as Error).message; }

    finally { busy.value = false; }

}

const planFields = [['merchant_limit', 'Batas toko'], ['user_limit', 'Batas pengguna'], ['product_limit', 'Batas produk'], ['trial_days', 'Uji coba (hari)']] as const;

const rows = computed(() => props.section === 'plans' ? listRows.value.map(row => ({ id: row.id, name: row.name, status: row.archived_at ? 'Diarsipkan' : row.is_default ? 'Default' : 'Tersedia', description: `${saleMoney(row.price_minor)} / ${row.billing_days} hari`, info: `${row.merchant_limit} toko · ${row.user_limit} pengguna · ${row.product_limit} produk`, plan: row })) : props.section === 'tenants' ? tenants.value.map(row => ({ id: row.id, name: row.name, status: status(row), description: `${row.plan_name ?? 'Tanpa paket'} · ${date(row.ends_at)}`, info: `${row.owner_name} · ${row.email} · ${row.branch_count} toko`, tenant: row })) : events.value.map(row => ({ id: row.id, name: eventName(row.kind) + (row.reversal_id ? ' · Sudah dibalik' : ''), status: saleMoney(row.amount_minor), description: `${row.tenant_name ?? 'Platform'} · ${date(row.created_at)}`, info: row.actor_name, event: row })));

function canReverse(id: number) { const row = events.value.find(e => e.id === id); return props.section === 'history' && row?.kind === 'payment_verified' && !row.reversal_id; }

async function reversed() { reversal.value = null; success.value = 'Pembayaran dibalik. Masa aktif, cashflow, dan laporan sudah disesuaikan.'; await load(page.value); }

function action(id: number, kind: string) {

    if (props.section === 'plans') { const row = plans.value.find(p => p.id === id)!; if (kind === 'archive') { selected.value = row; formError.value = ''; dialog.value = 'archive'; } else edit(row); }

    else if (props.section === 'tenants') activate(tenants.value.find(t => t.id === id)!);

    else { detail.value = events.value.find(e => e.id === id); dialog.value = 'detail'; }

}

watch(() => props.section, () => { search.value = ''; success.value = ''; dialog.value = ''; reversal.value = null; void load(); }, { immediate: true });


useLiveFilters([search], () => load());
</script>



<template>

    <div class="d-flex align-center justify-space-between flex-wrap ga-4 mb-6"><div><h1 class="text-h4">{{ title }}</h1><p class="text-body-2 text-medium-emphasis mt-1">Paket, akses pelanggan, dan verifikasi pembayaran manual.</p></div><VBtn v-if="section === 'plans'" prepend-icon="ri-add-line" @click="edit()">Tambah paket</VBtn></div>

    <VAlert v-if="error" type="error" variant="tonal" class="mb-4" role="alert">{{ error }} <VBtn variant="text" @click="load(page)">Coba lagi</VBtn></VAlert>

    <VAlert v-if="success" type="success" variant="tonal" class="mb-4" role="status">{{ success }}</VAlert>

    <VCard>

        <VCardText v-if="section === 'tenants'"><form class="d-flex ga-3" @submit.prevent="load()"><VTextField v-model="search" label="Cari tenant atau email pemilik" hide-details /></form></VCardText>

        <VProgressLinear v-if="loading" indeterminate color="primary" aria-label="Memuat data" />

        <VTable class="d-none d-md-block"><thead><tr><th scope="col" class="row-number">No.</th><th>{{ section === 'history' ? 'Perubahan' : 'Nama' }}</th><th>Status / nominal</th><th>Keterangan</th><th>Aksi</th></tr></thead><tbody><tr v-for="(row, rowIndex) in rows" :key="row.id"><td class="row-number">{{ ((section === 'plans' ? listPage - 1 : page - 1) * (section === 'plans' ? listSize : pageSize)) + rowIndex + 1 }}</td><td><p>{{ row.name }}</p><small>{{ row.info }}</small></td><td>{{ row.status }}</td><td>{{ row.description }}</td><td><VBtn variant="text" :disabled="section === 'plans' && !!plans.find(p => p.id === row.id)?.archived_at" @click="action(row.id, 'edit')">{{ section === 'plans' ? 'Ubah' : section === 'tenants' ? 'Aktivasi / perpanjang' : 'Detail' }}</VBtn><VBtn v-if="canReverse(row.id)" variant="text" color="error" @click="reversal = row.id">Koreksi / refund</VBtn><VBtn v-if="section === 'plans'" variant="text" color="secondary" :disabled="!!plans.find(p => p.id === row.id)?.archived_at || plans.find(p => p.id === row.id)?.is_default" @click="action(row.id, 'archive')">Arsipkan</VBtn></td></tr></tbody></VTable>

        <VExpansionPanels variant="accordion" class="d-md-none"><VExpansionPanel v-for="(row, rowIndex) in rows" :key="row.id"><VExpansionPanelTitle><span class="row-number mr-3">{{ ((section === 'plans' ? listPage - 1 : page - 1) * (section === 'plans' ? listSize : pageSize)) + rowIndex + 1 }}.</span>{{ row.name }} · {{ row.status }}</VExpansionPanelTitle><VExpansionPanelText><p>{{ row.info }}</p><p class="my-3">{{ row.description }}</p><VBtn variant="text" :disabled="section === 'plans' && !!plans.find(p => p.id === row.id)?.archived_at" @click="action(row.id, 'edit')">{{ section === 'plans' ? 'Ubah' : section === 'tenants' ? 'Aktivasi / perpanjang' : 'Detail' }}</VBtn><VBtn v-if="canReverse(row.id)" variant="text" color="error" @click="reversal = row.id">Koreksi / refund</VBtn><VBtn v-if="section === 'plans'" variant="text" color="secondary" :disabled="!!plans.find(p => p.id === row.id)?.archived_at || plans.find(p => p.id === row.id)?.is_default" @click="action(row.id, 'archive')">Arsipkan</VBtn></VExpansionPanelText></VExpansionPanel></VExpansionPanels>

        <VCardText v-if="!loading && !rows.length" class="text-center py-10">Belum ada data untuk ditampilkan.</VCardText>

        <ListPagination v-if="section === 'plans'" v-model:page-size="listSize" v-model="listPage" :length="listLast" :disabled="loading" /><ListPagination :page-size="pageSize" @update:page-size="pageSize = $event; load()" v-else :model-value="page" :length="last" :disabled="loading" @update:model-value="load" />

    </VCard>

    <SubscriptionReversalDialog :payment="reversal" @close="reversal = null" @saved="reversed" />

    <FormDialog :model-value="!!dialog" :title="dialog === 'plan' ? (selected ? 'Ubah paket' : 'Tambah paket') : dialog === 'payment' ? 'Verifikasi pembayaran langganan' : dialog === 'archive' ? 'Arsipkan paket' : 'Detail audit'" :busy="busy" :width="700" @update:model-value="!$event && (dialog = '')">

        <VAlert v-if="formError" type="error" variant="tonal" class="mb-4" role="alert">{{ formError }}</VAlert>

        <form v-if="dialog !== 'detail'" @submit.prevent="save">

            <template v-if="dialog === 'plan'"><p class="text-body-2 mb-5">Kuota paket yang sudah digunakan dikunci. Buat paket baru untuk mengubah hak pelanggan.</p><VRow><VCol cols="12"><VTextField v-model="form.name" label="Nama paket" required maxlength="120" /></VCol><VCol cols="12" sm="6"><NumberInput :precision="2" v-model.number="form.price" label="Harga per periode (Rp)"  min="0" step="1" required /></VCol><VCol cols="12" sm="6"><NumberInput :precision="2" v-model.number="form.billing_days" label="Durasi periode (hari)"  min="1" max="366" required /></VCol><VCol v-for="field in planFields" :key="field[0]" cols="12" sm="6"><NumberInput :precision="2" v-model.number="form[field[0]]" :label="field[1]"  :min="field[0] === 'trial_days' ? 0 : 1" required /></VCol></VRow><VSelect v-model="form.features" multiple chips :items="[{title:'Resep dan bahan',value:'recipes'},{title:'Promosi',value:'promotions'},{title:'Voucher dan poin',value:'loyalty'},{title:'Laporan lengkap',value:'advanced_reports'},{title:'Asisten AI',value:'ai'}]" label="Fitur paket" class="mb-5"/><VTextField v-model.number="form.ai_daily_limit" type="number" min="0" label="Kuota AI tenant / hari"/><VCheckbox v-model="form.recommended" label="Tandai sebagai rekomendasi"/><VAlert v-if="selected?.code" type="info" variant="tonal" class="mb-5">Perubahan membuat versi paket baru. Hak pelanggan aktif tetap mengikuti versi lama.</VAlert><VCheckbox v-model="form.staff_invitations" label="Izinkan undangan staf" /><VCheckbox v-model="form.is_default" label="Gunakan untuk pendaftaran baru (default)" /></template>

            <template v-else-if="dialog === 'payment'"><h3 class="text-h6 mb-5">{{ tenant?.name }}</h3><VSelect v-model="payment.subscription_plan_id" :items="plans.filter(p => !p.archived_at)" item-title="name" item-value="id" label="Paket" required /><NumberInput :precision="2" v-model.number="payment.periods" label="Jumlah periode"  min="1" max="12" required /><p class="mb-4">{{ chosen?.billing_days }} hari / periode · Total {{ saleMoney((chosen?.price_minor ?? 0) * payment.periods) }}</p><VAlert type="info" variant="tonal" class="mb-5">Perpanjangan paket aktif yang sama menambah masa berlaku. Aktivasi dari uji coba atau pergantian paket dimulai sekarang; sisa waktu sebelumnya tidak ditambahkan.</VAlert><VTextField v-model="payment.reference" label="Referensi bukti pembayaran" maxlength="120" required /><VTextarea v-model="payment.notes" label="Catatan verifikasi" maxlength="1000" rows="2" /><VCheckbox v-model="payment.payment_verified" label="Saya sudah memeriksa bukti pembayaran dan nominalnya" required /></template>

            <p v-else>Arsipkan {{ selected?.name }}? Langganan berjalan tetap berlaku, namun paket tidak bisa dipilih untuk aktivasi berikutnya.</p>

            <div class="d-flex justify-end flex-wrap ga-3 mt-6"><VBtn variant="tonal" color="secondary" :disabled="busy" @click="dialog = ''">Batal</VBtn><VBtn type="submit" :loading="busy" :disabled="dialog === 'payment' && (!payment.payment_verified || !chosen)">{{ dialog === 'payment' ? 'Aktifkan langganan' : dialog === 'plan' ? 'Simpan paket' : 'Arsipkan paket' }}</VBtn></div>

        </form>

        <template v-else-if="detail"><p>{{ eventName(detail.kind) }} · {{ detail.tenant_name ?? 'Platform' }}</p><p class="my-3">{{ detail.actor_name }} · {{ date(detail.created_at) }}</p><p>{{ saleMoney(detail.amount_minor) }} · {{ detail.reference ?? 'Tanpa pembayaran' }}</p><p class="my-3">{{ detail.notes }}</p><VDivider class="my-4" /><template v-for="part in [{ title: 'Sebelum', data: detail.before_snapshot }, { title: 'Sesudah', data: detail.after_snapshot }]" :key="part.title"><h3 class="text-h6 my-3">{{ part.title }}</h3><p v-if="!part.data">Belum ada data sebelumnya.</p><dl class="record-details"><template v-for="item in snapshot(part.data)" :key="item.label"><dt>{{ item.label }}</dt><dd>{{ item.value }}</dd></template></dl></template></template>

    </FormDialog>

</template>

