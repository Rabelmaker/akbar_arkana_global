<script setup lang="ts">
import { useLiveFilters } from './useLiveFilters';
import { onMounted, ref } from 'vue';
import FormDialog from './materialize/FormDialog.vue';
import ListPagination from './ListPagination.vue';
import { platformRequest as request } from './platformApi';
const pageSize = ref(10), historySize = ref(10);

type Branch = { id: number; tenant_id: number; name: string; tenant_name: string; timezone: string; archived_at: string | null; owner_email: string; is_demo: boolean };
type Audit = { id: number; action: string; actor_name: string; reason: string | null; created_at: string; after_snapshot: string };
const rows = ref<Branch[]>([]), page = ref(1), last = ref(1), search = ref(''), error = ref(''), loading = ref(false), busy = ref(false), formError = ref(''), success = ref('');
const dialog = ref(''), selected = ref<Branch>(), form = ref({ tenant_id: null as number | null, name: '', timezone: 'Asia/Jakarta', reason: '' });
const tenantSearch = ref(''), tenants = ref<{ id: number; name: string; email: string }[]>([]), finding = ref(false);
const history = ref<Audit[]>([]), historyPage = ref(1), historyLast = ref(1);
const labels: Record<string, string> = { branch_created: 'Toko dibuat', branch_updated: 'Profil diubah', branch_archived: 'Toko diarsipkan', branch_restored: 'Toko dipulihkan', admin_granted: 'Hak admin diberikan', admin_revoked: 'Hak admin dicabut', admin_invited: 'Admin diundang', admin_invitation_revoked: 'Undangan dicabut', admin_invitation_accepted: 'Undangan diterima' };
const date = (value: string) => new Date(value.includes('T') ? value : value.replace(' ', 'T') + 'Z').toLocaleString('id-ID');
function summary(value: string) { const data = JSON.parse(value); return [data.name, data.timezone, data.email, data.admin === undefined ? '' : data.admin ? 'Admin aktif' : 'Anggota biasa'].filter(Boolean).join(' · '); }
let version = 0, tenantVersion = 0;
async function load(target = 1) {
    const current = ++version; loading.value = true; error.value = '';
    try { const data = await request('branches?per_page=' + pageSize.value + '&page=' + target + '&search=' + encodeURIComponent(search.value)); if (current === version) { rows.value = data.data; page.value = data.current_page; last.value = data.last_page; } }
    catch (e) { if (current === version) error.value = (e as Error).message; }
    finally { if (current === version) loading.value = false; }
}
async function findTenants() {
    const current = ++tenantVersion; finding.value = true; formError.value = ''; form.value.tenant_id = null;
    try { const data = await request('tenants?search=' + encodeURIComponent(tenantSearch.value)); if (current === tenantVersion) tenants.value = data.data; }
    catch (e) { if (current === tenantVersion) formError.value = (e as Error).message; }
    finally { if (current === tenantVersion) finding.value = false; }
}
function open(kind: string, row?: Branch) {
    selected.value = row; formError.value = ''; dialog.value = kind;
    form.value = { tenant_id: row?.tenant_id ?? null, name: row?.name ?? '', timezone: row?.timezone ?? 'Asia/Jakarta', reason: '' };
    if (kind === 'new') { tenantSearch.value = ''; void findTenants(); }
}
async function inspect(row: Branch, target = 1) {
    selected.value = row; dialog.value = 'history'; busy.value = true; formError.value = '';
    try { const data = await request('branches/' + row.id + '/history?per_page=' + historySize.value + '&page=' + target); history.value = data.data; historyPage.value = data.current_page; historyLast.value = data.last_page; }
    catch (e) { formError.value = (e as Error).message; }
    finally { busy.value = false; }
}
async function save() {
    if (busy.value) return; busy.value = true; formError.value = ''; success.value = '';
    try {
        if (dialog.value === 'archive') await request('branches/' + selected.value!.id + '/archive', 'POST', { archived: !selected.value!.archived_at, reason: form.value.reason });
        else await request('branches' + (selected.value ? '/' + selected.value.id : ''), selected.value ? 'PUT' : 'POST', { name: form.value.name, timezone: form.value.timezone, reason: form.value.reason, ...(!selected.value ? { tenant_id: form.value.tenant_id } : {}) });
        dialog.value = ''; success.value = 'Perubahan toko tersimpan dan dicatat dalam audit.'; await load();
    } catch (e) { formError.value = (e as Error).message; }
    finally { busy.value = false; }
}
onMounted(() => void load());

useLiveFilters([search], () => load());
useLiveFilters([tenantSearch], () => findTenants());
</script>
<template>
    <div class="page-heading"><div><h1 class="text-h4">{{$ui("Manajemen toko")}}</h1><p class="text-body-2 text-medium-emphasis mt-1">{{$ui("Toko, penanggung jawab, dan riwayat pengelolaan tenant.")}}</p></div><VBtn prepend-icon="ri-add-line" @click="open('new')">{{$ui("Tambah toko")}}</VBtn></div>
    <VAlert v-if="error" type="error" variant="tonal" class="mb-5" role="alert">{{ error }}</VAlert><VAlert v-if="success" type="success" variant="tonal" class="mb-5" role="status">{{ success }}</VAlert>
    <VCard><VCardText><form class="d-flex ga-3" @submit.prevent="load()"><VTextField v-model="search" :label="$ui('Cari toko, tenant, atau email pemilik')" maxlength="150" hide-details /></form></VCardText><VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memuat toko')" />
        <VTable class="d-none d-md-block"><thead><tr><th scope="col">{{$ui("No.")}}</th><th scope="col">{{$ui("Toko / tenant")}}</th><th scope="col">{{$ui("Zona waktu")}}</th><th scope="col">{{$ui("Status")}}</th><th scope="col" class="text-end">{{$ui("Aksi")}}</th></tr></thead><tbody><tr v-for="(row, index) in rows" :key="row.id"><td>{{ (page - 1) * pageSize + index + 1 }}</td><td><p>{{ row.name }}</p><small>{{ row.tenant_name }} · {{ row.owner_email }}{{ row.is_demo ? $ui(' · Demo') : '' }}</small></td><td>{{ row.timezone }}</td><td><VChip :color="row.archived_at ? 'secondary' : 'success'" size="small" label>{{ row.archived_at ? $ui('Diarsipkan') : $ui('Aktif') }}</VChip></td><td class="text-end text-no-wrap"><VBtn :to="'/platform/branches/' + row.id + '/admins'" icon="ri-user-settings-line" :aria-label="$ui('Kelola admin')" variant="text" color="secondary" /><VBtn icon="ri-edit-line" :aria-label="$ui('Ubah toko')" variant="text" color="secondary" :disabled="!!row.archived_at" @click="open('edit', row)" /><VBtn :icon="row.archived_at ? 'ri-refresh-line' : 'ri-archive-line'" :aria-label="$ui((row.archived_at ? 'Pulihkan toko' : 'Arsipkan toko'))" variant="text" color="secondary" @click="open('archive', row)" /><VBtn icon="ri-history-line" :aria-label="$ui('Riwayat toko')" variant="text" color="secondary" :disabled="busy" @click="inspect(row)" /></td></tr></tbody></VTable>
        <VExpansionPanels variant="accordion" class="d-md-none"><VExpansionPanel v-for="(row, index) in rows" :key="row.id"><VExpansionPanelTitle><span class="row-number mr-3">{{ (page - 1) * pageSize + index + 1 }}.</span>{{ row.name }} · {{ row.archived_at ? $ui('Diarsipkan') : $ui('Aktif') }}</VExpansionPanelTitle><VExpansionPanelText><p>{{ row.tenant_name }} · {{ row.owner_email }}</p><p class="my-3">{{ row.timezone }}</p><div class="dialog-actions"><VBtn :to="'/platform/branches/' + row.id + '/admins'" variant="tonal" size="small">{{$ui("Kelola admin")}}</VBtn><VBtn variant="text" size="small" :disabled="!!row.archived_at" @click="open('edit', row)">{{$ui("Ubah toko")}}</VBtn><VBtn variant="text" size="small" @click="open('archive', row)">{{ row.archived_at ? $ui('Pulihkan toko') : $ui('Arsipkan toko') }}</VBtn><VBtn variant="text" size="small" :disabled="busy" @click="inspect(row)">{{$ui("Riwayat toko")}}</VBtn></div></VExpansionPanelText></VExpansionPanel></VExpansionPanels><p v-if="!loading && !rows.length" class="list-empty">{{$ui("Tidak ada toko untuk pencarian ini.")}}</p><ListPagination :page-size="pageSize" @update:page-size="pageSize = $event; load()" :model-value="page" :length="last" :disabled="loading" @update:model-value="load" />
    </VCard>
    <FormDialog :model-value="!!dialog" :title="$ui((dialog === 'history' ? 'Riwayat pengelolaan toko' : dialog === 'archive' ? (selected?.archived_at ? 'Pulihkan toko' : 'Arsipkan toko') : selected ? 'Ubah toko' : 'Tambah toko'))" :busy="busy" @update:model-value="!$event && (dialog = '')"><VAlert v-if="formError" type="error" variant="tonal" class="mb-5" role="alert">{{ formError }}</VAlert>
        <template v-if="dialog === 'history'"><p class="mb-4">{{ selected?.name }}</p><VSheet v-for="event in history" :key="event.id" border rounded class="pa-4 mb-3"><h3 class="text-h6">{{ labels[event.action] ?? event.action }}</h3><p class="text-body-2 my-2">{{ event.actor_name }} · {{ date(event.created_at) }}</p><p>{{ summary(event.after_snapshot) }}</p><p v-if="event.reason" class="mt-2">{{ event.reason }}</p></VSheet><p v-if="!history.length && !busy">{{$ui("Belum ada perubahan tercatat.")}}</p><ListPagination :page-size="historySize" @update:page-size="historySize = $event; selected && inspect(selected, 1)" :model-value="historyPage" :length="historyLast" :disabled="busy" @update:model-value="selected && inspect(selected, $event)" /></template>
        <form v-else @submit.prevent="save"><template v-if="dialog !== 'archive'"><template v-if="!selected"><div class="d-flex ga-3 mb-4"><VTextField v-model="tenantSearch" :label="$ui('Cari tenant / email pemilik')" hide-details /></div><VSelect v-model="form.tenant_id" :label="$ui('Tenant tujuan')" :items="$uiOptions(tenants.map(t => ({ title: t.name + ' · ' + t.email, value: t.id })))" required class="mb-5" /><p class="text-body-2 mb-5">{{$ui("Pemilik tenant otomatis menjadi admin toko. Kuota tetap mengikuti paket.")}}</p></template><VTextField v-model="form.name" :label="$ui('Nama toko')" required maxlength="120" class="mb-5" /><VSelect v-model="form.timezone" :label="$ui('Zona waktu')" :items="$uiOptions(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'])" class="mb-5" /><p v-if="selected" class="text-body-2 mb-5">{{$ui("Zona waktu dikunci setelah ada transaksi atau shift.")}}</p></template><p v-else class="mb-5">{{ selected?.name }}: {{ selected?.archived_at ? $ui('akses toko dipulihkan dengan data dan keanggotaan yang sama.') : $ui('riwayat tetap disimpan, akses operasional dan QR dihentikan, serta undangan aktif dicabut. Tutup shift dan selesaikan pesanan terlebih dahulu.') }}</p><VTextarea v-if="selected" v-model="form.reason" :label="$ui('Alasan perubahan')" maxlength="255" rows="2" required /><div class="dialog-actions mt-5"><VBtn type="submit" :loading="busy" :disabled="!selected && !form.tenant_id">{{ dialog === 'archive' ? (selected?.archived_at ? $ui('Pulihkan toko') : $ui('Arsipkan toko')) : $ui('Simpan toko') }}</VBtn><VBtn variant="tonal" color="secondary" :disabled="busy" @click="dialog = ''">{{$ui("Batal")}}</VBtn></div></form>
    </FormDialog>
</template>
