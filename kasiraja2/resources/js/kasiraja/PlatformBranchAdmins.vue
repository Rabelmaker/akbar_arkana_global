<script setup lang="ts">
import { useLiveFilters } from './useLiveFilters';
import { ref, watch } from 'vue';
import FormDialog from './materialize/FormDialog.vue';
import ListPagination from './ListPagination.vue';
import { platformRequest as request } from './platformApi';
const pageSize = ref(10), inviteSize = ref(10);

type Member = { id: number; name: string; email: string; is_admin: boolean; protected: boolean };
type Invite = { id: number; email: string; status: string; expires_at: string };
const props = defineProps<{ branch: number }>();
const branchInfo = ref<{ name: string; tenant_name: string; archived_at: string | null }>();
const members = ref<Member[]>([]), invitations = ref<Invite[]>([]), page = ref(1), last = ref(1), invitePage = ref(1), inviteLast = ref(1);
const search = ref(''), loading = ref(false), busy = ref(false), error = ref(''), formError = ref(''), success = ref('');
const dialog = ref(''), selected = ref<Member>(), selectedInvite = ref<Invite>(), email = ref(''), reason = ref(''), inviteUrl = ref(''), copied = ref(false);
const endpoint = () => 'branches/' + props.branch;
let version = 0;
async function load(target = 1, inviteTarget = 1) {
    const current = ++version; loading.value = true; error.value = '';
    try { const data = await request(endpoint() + '/admins?per_page=' + pageSize.value + '&page=' + target + '&invite_per_page=' + inviteSize.value + '&invite_page=' + inviteTarget + '&search=' + encodeURIComponent(search.value)); if (current !== version) return; branchInfo.value = data.branch; members.value = data.members.data; page.value = data.members.current_page; last.value = data.members.last_page; invitations.value = data.invitations.data; invitePage.value = data.invitations.current_page; inviteLast.value = data.invitations.last_page; }
    catch (e) { if (current === version) error.value = (e as Error).message; }
    finally { if (current === version) loading.value = false; }
}
function open(kind: string, row?: Member, invitation?: Invite) { dialog.value = kind; selected.value = row; selectedInvite.value = invitation; reason.value = email.value = formError.value = inviteUrl.value = ''; copied.value = false; }
async function save() {
    if (busy.value) return; busy.value = true; formError.value = ''; success.value = '';
    try {
        if (dialog.value === 'invite') { const data = await request(endpoint() + '/admin-invitations', 'POST', { email: email.value }); inviteUrl.value = location.origin + data.path; }
        else if (dialog.value === 'revoke') await request(endpoint() + '/admin-invitations/' + selectedInvite.value!.id + '/revoke', 'POST', { reason: reason.value });
        else await request(endpoint() + '/admins/' + selected.value!.id, 'PUT', { granted: !selected.value!.is_admin, reason: reason.value });
        if (dialog.value !== 'invite') dialog.value = '';
        success.value = 'Perubahan admin tersimpan dan dicatat dalam audit.'; await load(page.value, invitePage.value);
    } catch (e) { formError.value = (e as Error).message; }
    finally { busy.value = false; }
}
async function copy() { try { await navigator.clipboard.writeText(inviteUrl.value); copied.value = true; } catch { formError.value = 'Salin tautan dari kolom di bawah.'; } }
watch(() => props.branch, () => { dialog.value = ''; search.value = ''; void load(); }, { immediate: true });

useLiveFilters([search], () => load());
</script>
<template>
    <div class="page-heading"><div><h1 class="text-h4">{{$ui("Admin toko")}}</h1><p class="text-body-2 text-medium-emphasis mt-1">{{ branchInfo?.name }} · {{ branchInfo?.tenant_name }}</p></div><div class="dialog-actions"><VBtn to="/platform/branches" variant="tonal" color="secondary">{{$ui("Kembali ke toko")}}</VBtn><VBtn prepend-icon="ri-user-add-line" :disabled="loading || !!branchInfo?.archived_at" @click="open('invite')">{{$ui("Undang admin")}}</VBtn></div></div>
    <VAlert v-if="error" type="error" variant="tonal" class="mb-5" role="alert">{{ error }}</VAlert><VAlert v-if="success" type="success" variant="tonal" class="mb-5" role="status">{{ success }}</VAlert><VAlert v-if="branchInfo?.archived_at" type="warning" variant="tonal" class="mb-5">{{$ui("Toko diarsipkan. Pulihkan toko untuk mengubah admin atau undangan.")}}</VAlert>
    <VCard class="mb-6"><VCardTitle>{{$ui("Anggota dan penugasan admin")}}</VCardTitle><VCardText><p class="text-body-2 mb-4">{{$ui("Pemilik dilindungi. Pencabutan hak admin mempertahankan akun dan keanggotaan toko; peran lain tetap berlaku.")}}</p><form class="d-flex ga-3" @submit.prevent="load()"><VTextField v-model="search" :label="$ui('Cari nama atau email anggota')" hide-details maxlength="150" /></form></VCardText><VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memuat admin toko')" />
        <VTable class="d-none d-md-block"><thead><tr><th scope="col">{{$ui("No.")}}</th><th scope="col">{{$ui("Anggota")}}</th><th scope="col">{{$ui("Akses")}}</th><th scope="col" class="text-end">{{$ui("Aksi")}}</th></tr></thead><tbody><tr v-for="(row, index) in members" :key="row.id"><td>{{ (page - 1) * pageSize + index + 1 }}</td><td>{{ row.name }}<p class="text-body-2">{{ row.email }}</p></td><td><VChip :color="row.is_admin ? 'primary' : 'secondary'" size="small" label>{{ row.is_admin ? $ui('Admin') : $ui('Anggota') }}</VChip></td><td class="text-end"><span v-if="row.protected">{{$ui("Dilindungi")}}</span><VBtn v-else variant="text" :disabled="busy || !!branchInfo?.archived_at" @click="open('assign', row)">{{ row.is_admin ? $ui('Cabut admin') : $ui('Jadikan admin') }}</VBtn></td></tr></tbody></VTable>
        <VExpansionPanels variant="accordion" class="d-md-none"><VExpansionPanel v-for="(row, index) in members" :key="row.id"><VExpansionPanelTitle><span class="row-number mr-3">{{ (page - 1) * pageSize + index + 1 }}.</span>{{ row.name }} · {{ row.is_admin ? $ui('Admin') : $ui('Anggota') }}</VExpansionPanelTitle><VExpansionPanelText><p class="mb-4">{{ row.email }}</p><p v-if="row.protected">{{$ui("Akses pemilik / Super Admin dilindungi.")}}</p><VBtn v-else variant="tonal" size="small" :disabled="busy || !!branchInfo?.archived_at" @click="open('assign', row)">{{ row.is_admin ? $ui('Cabut admin') : $ui('Jadikan admin') }}</VBtn></VExpansionPanelText></VExpansionPanel></VExpansionPanels><p v-if="!loading && !members.length" class="list-empty">{{$ui("Tidak ada anggota untuk pencarian ini.")}}</p><ListPagination :page-size="pageSize" @update:page-size="pageSize = $event; load()" :model-value="page" :length="last" :disabled="loading" @update:model-value="load($event, invitePage)" />
    </VCard>
    <VCard><VCardTitle>{{$ui("Undangan admin")}}</VCardTitle><VCardSubtitle class="pb-5">{{$ui("Undangan bertoken berlaku tujuh hari dan hanya dapat diterima oleh email tujuan.")}}</VCardSubtitle><VTable class="d-none d-md-block"><thead><tr><th scope="col">{{$ui("No.")}}</th><th scope="col">{{$ui("Email")}}</th><th scope="col">{{$ui("Status")}}</th><th scope="col">{{$ui("Berlaku hingga")}}</th><th scope="col" class="text-end">{{$ui("Aksi")}}</th></tr></thead><tbody><tr v-for="(row, index) in invitations" :key="row.id"><td>{{ (invitePage - 1) * inviteSize + index + 1 }}</td><td>{{ row.email }}</td><td>{{ row.status }}</td><td>{{ new Date(row.expires_at.replace(' ', 'T') + 'Z').toLocaleString('id-ID') }}</td><td class="text-end"><VBtn v-if="row.status === 'Menunggu'" variant="text" :disabled="busy || !!branchInfo?.archived_at" @click="open('revoke', undefined, row)">{{$ui("Cabut undangan")}}</VBtn></td></tr></tbody></VTable><VExpansionPanels variant="accordion" class="d-md-none"><VExpansionPanel v-for="(row, index) in invitations" :key="row.id"><VExpansionPanelTitle><span class="row-number mr-3">{{ (invitePage - 1) * inviteSize + index + 1 }}.</span>{{ row.email }} · {{ row.status }}</VExpansionPanelTitle><VExpansionPanelText><p class="mb-4">{{$ui("Berlaku hingga")}} {{ new Date(row.expires_at.replace(' ', 'T') + 'Z').toLocaleString('id-ID') }}</p><VBtn v-if="row.status === 'Menunggu'" variant="tonal" size="small" :disabled="busy || !!branchInfo?.archived_at" @click="open('revoke', undefined, row)">{{$ui("Cabut undangan")}}</VBtn></VExpansionPanelText></VExpansionPanel></VExpansionPanels><p v-if="!loading && !invitations.length" class="list-empty">{{$ui("Belum ada undangan admin.")}}</p><ListPagination :page-size="inviteSize" @update:page-size="inviteSize = $event; load(page, 1)" :model-value="invitePage" :length="inviteLast" :disabled="loading" @update:model-value="load(page, $event)" /></VCard>
    <FormDialog :model-value="!!dialog" :title="$ui((dialog === 'invite' ? 'Undang admin toko' : dialog === 'revoke' ? 'Cabut undangan admin' : selected?.is_admin ? 'Cabut hak admin' : 'Jadikan admin toko'))" :busy="busy" @update:model-value="!$event && (dialog = '')"><VAlert v-if="formError" type="error" variant="tonal" class="mb-5" role="alert">{{ formError }}</VAlert>
        <template v-if="inviteUrl"><VAlert type="success" variant="tonal" class="mb-5">{{$ui("Undangan dibuat. Salin dan bagikan tautan ini kepada")}} {{ email }}{{$ui(". Tautan hanya ditampilkan sekarang.")}}</VAlert><VTextField :model-value="inviteUrl" :label="$ui('Tautan undangan')" readonly /><VBtn variant="tonal" class="mt-4" @click="copy">{{ copied ? $ui('Tautan disalin') : $ui('Salin tautan') }}</VBtn></template>
        <form v-else @submit.prevent="save"><template v-if="dialog === 'invite'"><p class="mb-5">{{$ui("Penerima login atau mendaftar dengan email tujuan, lalu menerima undangan. Kuota pengguna dan langganan diverifikasi kembali saat diterima. Undangan tidak dikirim melalui email secara otomatis.")}}</p><VTextField v-model="email" :label="$ui('Email calon admin')" type="email" maxlength="254" required /></template><template v-else><p class="mb-5">{{ dialog === 'revoke' ? selectedInvite?.email : selected?.name }} · {{ branchInfo?.name }}</p><VAlert v-if="dialog === 'assign'" type="info" variant="tonal" class="mb-5">{{ selected?.is_admin ? $ui('Hak admin dicabut. Akun dan keanggotaan tetap tersedia; tanpa peran lain, pengguna menjadi staf.') : $ui('Admin dapat mengelola katalog, pengguna, pengaturan, dan operasional toko ini.') }}</VAlert><VTextarea v-model="reason" :label="$ui('Alasan perubahan')" maxlength="255" rows="2" required /></template><div class="dialog-actions mt-5"><VBtn type="submit" :loading="busy">{{ dialog === 'invite' ? $ui('Buat undangan') : $ui('Simpan perubahan') }}</VBtn><VBtn variant="tonal" color="secondary" :disabled="busy" @click="dialog = ''">{{$ui("Batal")}}</VBtn></div></form>
    </FormDialog>
</template>
