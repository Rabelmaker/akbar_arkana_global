<script setup lang="ts">
import { apiFetch } from './http';

import {useStoreAccess} from './useStoreAccess';
const {can}=useStoreAccess();
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { VCardItem, VTabs, VTab } from 'vuetify/components';
import { useMerchantContext } from './merchantContext';
import { usePreferences } from './preferences';
import CheckoutSettings from './CheckoutSettings.vue';
import LoyaltySettings from './LoyaltySettings.vue';
import BranchLogo from './BranchLogo.vue';
import RegionPicker from './RegionPicker.vue';
import { notify, confirmDelete } from './alerts';
import FormDialog from './materialize/FormDialog.vue';
const { t } = usePreferences();
const context = useMerchantContext();
const contactFields = [
    { key: 'phone', id: 'Telepon', en: 'Phone', type: 'tel', max: 32 },
    { key: 'whatsapp', id: 'WhatsApp', en: 'WhatsApp', type: 'tel', max: 32 },
    { key: 'email', id: 'Email toko', en: 'Store email', type: 'email', max: 254 },
    { key: 'website', id: 'Situs web', en: 'Website', type: 'url', max: 255 },
] as const;
type Field = 'province' | 'city' | 'district' | 'postal_code' | typeof contactFields[number]['key'] | 'name' | 'timezone' | 'address' | 'bank_name' | 'bank_account_name' | 'bank_account_number';
type Profile = { id: number; logo_url: string | null; payment_qr_url: string | null; province_code: string | null; city_code: string | null; district_code: string | null } & Record<Field, string | null>;
const saved = ref<Profile>();
const tab = ref('information'), bankOpen = ref(false), bankBusy = ref(false);
const bankDraft = ref({ bank_name: '', bank_account_number: '', bank_account_name: '' });
const fileInput = ref<HTMLInputElement>(), dragging = ref(false);
const tabs = [{ value: 'checkout', id: 'Pajak dan struk', en: 'Tax & Receipt', icon: 'ri-receipt-line' }, { value: 'information', id: 'Identitas toko', en: 'Store information', icon: 'ri-store-2-line' }, { value: 'contacts', id: 'Kontak', en: 'Store contacts', icon: 'ri-contacts-line' }, { value: 'bank', id: 'Rekening', en: 'Payment account', icon: 'ri-bank-card-line' }, { value: 'qr', id: 'QRIS', en: 'QRIS', icon: 'ri-qr-code-line' }, { value: 'loyalty', id: 'Poin pelanggan', en: 'Customer points', icon: 'ri-medal-line' }];
const profile = ref<Profile>(), loading = ref(false), busy = ref(false), qrBusy = ref(false);
const errors = ref<Record<string, string[]>>({});
const qrFile = ref<File[]>([]), localPreview = ref('');
const zones = computed(() => [...new Set(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura', ...(profile.value?.timezone ? [profile.value.timezone] : [])])]);
const qrSource = computed(() => localPreview.value || profile.value?.payment_qr_url || '');
watch(() => qrFile.value[0], file => { if (localPreview.value) URL.revokeObjectURL(localPreview.value); localPreview.value = file ? URL.createObjectURL(file) : '';  });
onUnmounted(() => { if (localPreview.value) URL.revokeObjectURL(localPreview.value); });
async function json(response: Response) {
    const body = await response.json().catch(() => ({ message: t('Sesi atau koneksi bermasalah. Muat ulang halaman.', 'Session or connection failed. Reload the page.') }));
    if (!response.ok) { errors.value = body.errors ?? {}; throw new Error(Object.values(body.errors ?? {}).flat().join(' ') || body.message); }
    return body;
}
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '';
async function load() {
    loading.value = true; 
    try { profile.value = await json(await apiFetch('/api/v1/merchant-profile', { headers: { Accept: 'application/json' } })); saved.value = { ...profile.value! }; }
    catch (e) { await notify('error', (e as Error).message); }
    finally { loading.value = false; }
}
async function save() {
    if (!profile.value || busy.value || qrBusy.value) return;
    const { id, payment_qr_url: _qr, ...data } = profile.value;
    busy.value = true;   errors.value = {};
    try {
        profile.value = await json(await apiFetch('/api/v1/merchant-profile/' + id, { method: 'PUT', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(data) }));
        saved.value = { ...profile.value! }; await context.request(); await notify('success', t('Pengaturan toko berhasil disimpan.', 'Store settings saved.'));
    } catch (e) { await notify('error', (e as Error).message); }
    finally { busy.value = false; }
}
async function saveQr(remove = false) {
    if (!profile.value || busy.value || qrBusy.value || (!remove && !qrFile.value.length)) return;
    if (remove && !await confirmDelete('Hapus gambar QR pembayaran yang tersimpan?')) return;
    if (!remove && qrFile.value[0] && (qrFile.value[0].size > 3 * 1024 * 1024 || !['image/png', 'image/jpeg', 'image/webp'].includes(qrFile.value[0].type))) { await notify('error', t('Gunakan PNG, JPG, atau WebP maksimal 3 MB.', 'Use PNG, JPG or WebP up to 3 MB.')); return; }
    qrBusy.value = true;  
    const body = new FormData(); if (qrFile.value[0]) body.append('qr', qrFile.value[0]);
    try {
        const data = await json(await apiFetch('/api/v1/merchant-profile/' + profile.value.id + '/payment-qr', { method: remove ? 'DELETE' : 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: remove ? undefined : body }));
        profile.value.payment_qr_url = data.payment_qr_url; qrFile.value = []; 
        await notify('success', remove ? t('QRIS dihapus.', 'QRIS removed.') : t('QRIS berhasil disimpan.', 'QRIS saved.'));
    } catch (e) { await notify('error', (e as Error).message); }
    finally { qrBusy.value = false; }
}
function editBank() {
    if (!profile.value) return;
    bankDraft.value = { bank_name: profile.value.bank_name ?? '', bank_account_number: profile.value.bank_account_number ?? '', bank_account_name: profile.value.bank_account_name ?? '' };  errors.value = {}; bankOpen.value = true;
}
async function saveBank() {
    if (!saved.value || !profile.value || bankBusy.value) return;
    bankBusy.value = true;  errors.value = {};
    try {
        const data = await json(await apiFetch('/api/v1/merchant-profile/' + profile.value.id, { method: 'PUT', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify({ ...saved.value, ...bankDraft.value }) }));
        saved.value = data; Object.assign(profile.value, { bank_name: data.bank_name, bank_account_number: data.bank_account_number, bank_account_name: data.bank_account_name }); bankOpen.value = false; await notify('success', t('Rekening berhasil disimpan.', 'Payment account saved'));
    } catch (e) { await notify('error', (e as Error).message); }
    finally { bankBusy.value = false; }
}
function selectFile(files: FileList | null) {
    if (busy.value || qrBusy.value || !files?.length) return;
    const file = files[0];
    if (files.length !== 1 || file.size > 3 * 1024 * 1024 || !['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) { qrFile.value = []; if (fileInput.value) fileInput.value.value = ''; void notify('error', t('Pilih satu gambar PNG, JPG, atau WebP maksimal 3 MB.', 'Choose one PNG, JPG or WebP image up to 3 MB.')); return; }
     qrFile.value = [file];  if (fileInput.value) fileInput.value.value = '';
}
function dropFile(event: DragEvent) { dragging.value = false; selectFile(event.dataTransfer?.files ?? null); }
onMounted(load);
</script>
<template>
    <p class="text-body-2 text-medium-emphasis mb-6">{{ t('Atur identitas toko, pembayaran, struk, serta program pelanggan.', 'Manage your store identity, contacts and payment account.') }}</p>
    
    
    <VBtn v-if="!profile && !loading" variant="tonal" @click="load">{{$ui("Muat ulang pengaturan toko")}}</VBtn>
    <VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memuat pengaturan toko')" class="mb-6" />
    <VTabs data-tour="store-settings" v-if="profile" v-model="tab" color="primary" show-arrows class="branch-settings-tabs mb-6" :aria-label="$ui('Bagian pengaturan toko')"><VTab v-for="item in tabs" :id="'settings-tab-' + item.value" :key="item.value" :value="item.value" :prepend-icon="item.icon" :aria-controls="'settings-panel-' + item.value">{{ t(item.id, item.en) }}</VTab></VTabs>
    <CheckoutSettings v-if="profile && tab === 'checkout'" :merchant="profile.id" /><LoyaltySettings v-if="profile && tab === 'loyalty'" :merchant="profile.id" />
    <form v-if="profile && ['information', 'contacts'].includes(tab)" @submit.prevent="save">
        <VCard v-if="tab === 'information'" id="settings-panel-information" role="tabpanel" aria-labelledby="settings-tab-information" class="mb-6"><VCardItem><template #prepend><VAvatar color="primary" variant="tonal" rounded><VIcon icon="ri-store-2-line" /></VAvatar></template><VCardTitle>{{ t('Informasi toko', 'Store information') }}</VCardTitle><VCardSubtitle>{{ t('Identitas dan lokasi usaha', 'Business identity and location') }}</VCardSubtitle></VCardItem>
            <VCardText><BranchLogo :merchant="profile.id" :url="profile.logo_url" @updated="profile.logo_url = $event" /><VRow><VCol cols="12" md="8"><VTextField v-model="profile.name" :label="t('Nama toko', 'Store name')" :error-messages="errors.name" maxlength="120" required :disabled="busy" /></VCol><VCol cols="12" md="4"><VSelect v-model="profile.timezone" :label="t('Zona waktu', 'Timezone')" :items="$uiOptions(zones)" :error-messages="errors.timezone" :disabled="busy" required /></VCol><VCol cols="12"><VTextarea v-model="profile.address" :label="t('Alamat lengkap', 'Full address')" :error-messages="errors.address" rows="2" auto-grow maxlength="500" :disabled="busy" /></VCol><RegionPicker :profile="profile" :errors="errors" @change="Object.assign(profile!, $event)" /><VCol cols="12" sm="6"><VTextField v-model="profile.postal_code" :label="$ui('Kode pos')" maxlength="20" inputmode="numeric" :error-messages="errors.postal_code" :disabled="busy" /></VCol></VRow></VCardText></VCard>
        <VCard v-if="tab === 'contacts'" id="settings-panel-contacts" role="tabpanel" aria-labelledby="settings-tab-contacts" class="mb-6"><VCardItem><template #prepend><VAvatar color="primary" variant="tonal" rounded><VIcon icon="ri-contacts-line" /></VAvatar></template><VCardTitle>{{ t('Kontak toko', 'Store contacts') }}</VCardTitle><VCardSubtitle>{{ t('Informasi kontak untuk pelanggan', 'Customer contact information') }}</VCardSubtitle></VCardItem><VCardText><VRow><VCol v-for="field in contactFields" :key="field.key" cols="12" sm="6"><VTextField v-model="profile[field.key]" :label="t(field.id, field.en)" :type="field.type" :maxlength="field.max" :error-messages="errors[field.key]" :disabled="busy" /></VCol></VRow></VCardText></VCard>
        <div class="d-flex justify-end mb-8"><VBtn type="submit" prepend-icon="ri-save-line" :loading="busy" :disabled="(qrBusy) || !can('settings.update')">{{ t('Simpan pengaturan', 'Save settings') }}</VBtn></div>
    </form>
        <VCard v-if="profile && tab === 'bank'" id="settings-panel-bank" role="tabpanel" aria-labelledby="settings-tab-bank" class="mb-6"><VCardItem><template #prepend><VAvatar color="primary" variant="tonal" rounded><VIcon icon="ri-bank-card-line" /></VAvatar></template><VCardTitle>{{ t('Rekening pembayaran', 'Payment account') }}</VCardTitle><VCardSubtitle>{{ t('Rekening tujuan transfer toko', 'Store transfer destination') }}</VCardSubtitle></VCardItem><VCardText><VRow><VCol cols="12" md="6" lg="5"><VSheet border rounded class="bank-account-card pa-6 h-100"><div class="d-flex align-center justify-space-between ga-3 mb-8"><VIcon icon="ri-bank-line" color="primary" size="30" /><span class="text-overline">{{ t('Rekening toko', 'Store account') }}</span></div><p class="text-subtitle-1 font-weight-medium mb-3">{{ profile.bank_name || t('Nama bank', 'Bank name') }}</p><p class="account-number text-h5 mb-3">{{ profile.bank_account_number || '•••• •••• ••••' }}</p><p class="text-body-2 text-medium-emphasis mb-0">{{ profile.bank_account_name || t('Nama pemilik rekening', 'Account holder name') }}</p></VSheet></VCol></VRow><div class="d-flex justify-end mt-5"><VBtn :prepend-icon="profile.bank_account_number ? 'ri-edit-line' : 'ri-add-line'" @click="editBank">{{ profile.bank_account_number ? t('Ubah rekening', 'Edit account') : t('Tambah rekening', 'Add account') }}</VBtn></div></VCardText></VCard>
    <VCard v-if="profile && tab === 'qr'" id="settings-panel-qr" role="tabpanel" aria-labelledby="settings-tab-qr"><VCardItem><template #prepend><VAvatar color="primary" variant="tonal" rounded><VIcon icon="ri-qr-code-line" /></VAvatar></template><VCardTitle>{{ t('QRIS', 'QRIS') }}</VCardTitle><VCardSubtitle>{{ t('Unggah gambar QR pembayaran milik toko', 'Upload your store payment QR image') }}</VCardSubtitle></VCardItem><VCardText><VRow><VCol cols="12" md="5"><div class="payment-qr-preview"><img v-if="qrSource" :src="qrSource" :alt="t('QR pembayaran toko', 'Store payment QR')" /><div v-else class="text-center pa-6"><VIcon icon="ri-qr-code-line" size="64" color="secondary" /><p class="text-body-2 mt-4">{{ t('Belum ada QR pembayaran', 'No payment QR uploaded') }}</p></div></div><p v-if="localPreview" class="text-caption mt-3">{{ t('Pratinjau · belum disimpan', 'Preview · not saved') }}</p></VCol><VCol cols="12" md="7"><div class="qr-dropzone" :class="{ 'is-dragging': dragging, 'is-disabled': busy || qrBusy }" @dragover.prevent="dragging = !busy && !qrBusy" @dragleave.prevent="dragging = false" @drop.prevent="dropFile">
<input ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" :aria-label="t('Gambar QRIS', 'QRIS image')" :disabled="busy || qrBusy" @change="selectFile(($event.target as HTMLInputElement).files)" />
<VIcon icon="ri-upload-cloud-2-line" size="36" color="primary" /><p class="text-subtitle-1 mt-4 mb-2">{{ t('Tarik gambar QR ke sini', 'Drop your QR image here') }}</p><p class="text-body-2 text-medium-emphasis mb-4">{{ qrFile[0]?.name || t('atau pilih gambar dari perangkat', 'or choose an image from your device') }}</p><VBtn variant="tonal" :disabled="busy || qrBusy" @click="fileInput?.click()">{{ t('Pilih gambar', 'Choose image') }}</VBtn></div><p class="text-body-2 text-medium-emphasis mt-4">{{ t('PNG, JPG, atau WebP; maksimal 3 MB. Ukuran 128–4096 piksel. Pastikan nama penerima dan QR terbaca. Gambar disimpan terpisah dari formulir pengaturan.', 'PNG, JPG or WebP; up to 3 MB and 128–4096 pixels. Ensure the recipient and QR are readable. Images are saved separately from store settings.') }}</p><div class="d-flex flex-wrap ga-3 mt-5"><VBtn prepend-icon="ri-upload-line" :disabled="(!qrFile.length || busy) || !can('settings.update')" :loading="qrBusy" @click="saveQr()">{{ t('Simpan QR', 'Save QR') }}</VBtn><VBtn v-if="profile.payment_qr_url" color="error" variant="text" :disabled="(busy || qrBusy) || !can('settings.update')" @click="saveQr(true)">{{ t('Hapus QR', 'Remove QR') }}</VBtn></div></VCol></VRow></VCardText></VCard>
    <FormDialog :model-value="bankOpen" :title="profile?.bank_account_number ? t('Ubah rekening', 'Edit account') : t('Tambah rekening', 'Add account')" :busy="bankBusy" :width="560" @update:model-value="bankOpen = $event">
        
        <form @submit.prevent="saveBank"><VTextField v-model="bankDraft.bank_name" :label="t('Nama bank', 'Bank name')" maxlength="100" required :disabled="bankBusy" :error-messages="errors.bank_name" class="mb-5" /><VTextField v-model="bankDraft.bank_account_number" :label="t('Nomor rekening', 'Account number')" maxlength="40" inputmode="numeric" required :disabled="bankBusy" :error-messages="errors.bank_account_number" class="mb-5" /><VTextField v-model="bankDraft.bank_account_name" :label="t('Nama pemilik rekening', 'Account holder name')" maxlength="120" required :disabled="bankBusy" :error-messages="errors.bank_account_name" /><div class="d-flex justify-end flex-wrap ga-3 mt-6"><VBtn variant="tonal" color="secondary" :disabled="bankBusy" @click="bankOpen = false">{{ t('Batal', 'Cancel') }}</VBtn><VBtn type="submit" :loading="bankBusy" :disabled="!can('settings.update')">{{ t('Simpan rekening', 'Save account') }}</VBtn></div></form>
    </FormDialog>
</template>
<style scoped>
.branch-settings-tabs :deep(.v-slide-group__content) { gap: 8px; }
@media (max-width: 1023px) {
    .branch-settings-tabs { height: auto !important; }
    .branch-settings-tabs :deep(.v-slide-group__container) { display: block; contain: none; overflow: visible; min-width: 0; }
    .branch-settings-tabs :deep(.v-slide-group__content) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); width: 100%; max-width: 100%; transform: none !important; }
    .branch-settings-tabs :deep(.v-slide-group__prev), .branch-settings-tabs :deep(.v-slide-group__next) { display: none; }
    .branch-settings-tabs :deep(.v-tab) { width: 100%; min-width: 0; height: 48px; font-size: 12px; padding-inline: 8px; }
}
.qr-dropzone { padding: 28px 20px; border: 2px dashed rgba(var(--v-theme-on-surface), .22); border-radius: 10px; text-align: center; transition: background-color 160ms ease, border-color 160ms ease; }
.qr-dropzone.is-dragging, .qr-dropzone:focus-within { border-color: rgb(var(--v-theme-primary)); background: rgba(var(--v-theme-primary), .06); }
.qr-dropzone.is-disabled { opacity: .6; }
.sr-only { position: absolute; width: 1px; height: 1px; padding: 0; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
.v-card-subtitle { white-space: normal; line-height: 1.5; }
.bank-account-card { background: rgba(var(--v-theme-primary), .045); }
.account-number { overflow-wrap: anywhere; font-variant-numeric: tabular-nums; letter-spacing: .06em; }
.payment-qr-preview { min-height: 240px; padding: 20px; background: #fff; border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity)); border-radius: 8px; display: flex; align-items: center; justify-content: center; color: #686868; }
.payment-qr-preview img { display: block; width: 100%; max-width: 300px; height: 300px; object-fit: contain; }
@media (max-width: 599px) { .payment-qr-preview img { height: 240px; } }
</style>
