<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import FormDialog from './materialize/FormDialog.vue';
import { apiFetch } from './http';
import { usePreferences } from './preferences';

const { t } = usePreferences();
const available = ref(false), enabled = ref(false), pending = ref(false), loading = ref(true), loadError = ref('');
const open = ref(false), busy = ref(false), error = ref(''), password = ref(''), code = ref(''), secret = ref(''), qr = ref('');
const recoveryCodes = ref<string[]>([]);
type Action = 'enable' | 'disable' | 'codes' | 'regenerate' | 'cancel';
const action = ref<Action>('enable');
const step = ref<'password' | 'setup' | 'codes'>('password');
const title = computed(() => action.value === 'disable' ? t('Nonaktifkan 2FA', 'Disable 2FA') : action.value === 'cancel' ? t('Batalkan pengaturan 2FA', 'Cancel 2FA setup') : step.value === 'codes' ? t('Kode pemulihan 2FA', '2FA recovery codes') : action.value === 'codes' || action.value === 'regenerate' ? t('Kelola kode pemulihan', 'Manage recovery codes') : t('Aktifkan autentikasi dua faktor', 'Enable two-factor authentication'));

async function request(path: string, body?: object, method = body ? 'POST' : 'GET') {
    const response = await apiFetch(path, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined, cache: 'no-store' });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        if (response.status === 423) { step.value = 'password'; secret.value = ''; qr.value = ''; recoveryCodes.value = []; }
        throw new Error(data.message ?? t('Pengaturan 2FA gagal. Coba lagi.', 'Unable to update 2FA. Try again.'));
    }
    return data;
}
async function load() {
    loading.value = true; loadError.value = '';
    try {
        const status = await request('/api/v1/account/security');
        available.value = status.available; enabled.value = status.enabled; pending.value = status.pending;
    } catch (e) { loadError.value = (e as Error).message; }
    finally { loading.value = false; }
}
function clearSensitive() { password.value = ''; code.value = ''; secret.value = ''; qr.value = ''; recoveryCodes.value = []; error.value = ''; }
function begin(next: Action) { clearSensitive(); action.value = next; step.value = 'password'; open.value = true; }
function close() { if (busy.value) return; open.value = false; clearSensitive(); }
async function submit() {
    if (busy.value) return;
    busy.value = true; error.value = '';
    try {
        if (step.value === 'setup') {
            await request('/user/confirmed-two-factor-authentication', { code: code.value });
            enabled.value = true; pending.value = false; code.value = ''; secret.value = ''; qr.value = '';
            action.value = 'codes'; step.value = 'password';
            recoveryCodes.value = await request('/user/two-factor-recovery-codes'); step.value = 'codes';
        } else {
            await request('/user/confirm-password', { password: password.value });
            if (action.value === 'enable') {
                await request('/user/two-factor-authentication', {}); pending.value = true;
                secret.value = (await request('/user/two-factor-secret-key')).secretKey;
                qr.value = (await request('/user/two-factor-qr-code')).svg;
                step.value = 'setup';
            } else if (action.value === 'disable' || action.value === 'cancel') {
                await request('/user/two-factor-authentication', undefined, 'DELETE');
                enabled.value = false; pending.value = false; open.value = false; clearSensitive();
            } else {
                if (action.value === 'regenerate') await request('/user/two-factor-recovery-codes', {});
                recoveryCodes.value = await request('/user/two-factor-recovery-codes'); step.value = 'codes';
            }
        }
    } catch (e) { error.value = (e as Error).message; }
    finally { password.value = ''; busy.value = false; }
}
onMounted(load);
</script>

<template>
    <VCard class="mt-6" data-testid="account-two-factor">
        <VCardText class="pa-6">
            <div class="d-flex align-start ga-4 mb-4"><VAvatar color="primary" variant="tonal"><VIcon icon="ri-shield-keyhole-line" /></VAvatar><div class="flex-grow-1"><h2 class="text-h6">{{ t('Autentikasi dua faktor', 'Two-factor authentication') }}</h2><p class="text-body-2 text-medium-emphasis mt-1">{{ t('Opsional untuk setiap akun. Tambahkan kode autentikator saat masuk untuk melindungi akun Anda.', 'Optional for every account. Add an authenticator code at sign in to protect your account.') }}</p></div></div>
            <VProgressLinear v-if="loading" indeterminate :aria-label="t('Memuat keamanan akun', 'Loading account security')" />
            <VAlert v-else-if="loadError" type="error" variant="tonal" role="alert">{{ loadError }}<VBtn variant="text" @click="load">{{ t('Coba lagi', 'Try again') }}</VBtn></VAlert>
            <p v-else-if="!available" class="text-body-2">{{ t('2FA belum tersedia. Hubungi pengelola aplikasi.', '2FA is unavailable. Contact the application administrator.') }}</p>
            <template v-else>
                <VChip class="mb-5" :color="enabled ? 'success' : pending ? 'warning' : 'secondary'" size="small">{{ enabled ? t('Aktif', 'Enabled') : pending ? t('Menunggu konfirmasi', 'Awaiting confirmation') : t('Belum aktif', 'Not enabled') }}</VChip>
                <div class="d-flex flex-wrap ga-3">
                    <template v-if="enabled"><VBtn variant="tonal" @click="begin('codes')">{{ t('Lihat kode pemulihan', 'View recovery codes') }}</VBtn><VBtn color="error" variant="text" @click="begin('disable')">{{ t('Nonaktifkan 2FA', 'Disable 2FA') }}</VBtn></template>
                    <template v-else><VBtn @click="begin('enable')">{{ pending ? t('Lanjutkan pengaturan', 'Continue setup') : t('Aktifkan 2FA', 'Enable 2FA') }}</VBtn><VBtn v-if="pending" variant="text" @click="begin('cancel')">{{ t('Batalkan pengaturan', 'Cancel setup') }}</VBtn></template>
                </div>
            </template>
        </VCardText>
    </VCard>
    <FormDialog :model-value="open" :title="title" :busy="busy" :width="600" @update:model-value="close">
        <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
        <template v-if="step === 'codes'">
            <p class="mb-5">{{ t('Simpan kode ini di tempat aman. Setiap kode hanya dapat dipakai sekali jika autentikator tidak tersedia.', 'Store these codes securely. Each code can be used once if your authenticator is unavailable.') }}</p>
            <div class="recovery-grid mb-6"><code v-for="value in recoveryCodes" :key="value">{{ value }}</code></div>
            <div class="dialog-actions justify-end"><VBtn variant="tonal" @click="begin('regenerate')">{{ t('Buat kode pemulihan baru', 'Generate new recovery codes') }}</VBtn><VBtn @click="close">{{ t('Kode sudah disimpan', 'Codes saved') }}</VBtn></div>
        </template>
        <form v-else class="d-flex flex-column ga-4" @submit.prevent="submit">
            <template v-if="step === 'setup'">
                <p>{{ t('Pindai kode QR dengan aplikasi autentikator, atau masukkan kunci secara manual. Lalu masukkan kode enam digit untuk mengaktifkan 2FA.', 'Scan the QR code with an authenticator app, or enter the key manually. Then enter the six-digit code to enable 2FA.') }}</p>
                <div class="qr-code align-self-center" :aria-label="t('Kode QR autentikator', 'Authenticator QR code')" v-html="qr" />
                <VSheet border rounded="lg" class="pa-4"><p class="text-caption mb-2">{{ t('Kunci pengaturan manual', 'Manual setup key') }}</p><code class="text-break">{{ secret }}</code></VSheet>
                <VTextField v-model="code" :label="t('Kode verifikasi', 'Verification code')" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required :disabled="busy" hide-details />
            </template>
            <template v-else>
                <p v-if="action === 'disable'">{{ t('Setelah dinonaktifkan, login hanya meminta kata sandi. Konfirmasikan kata sandi akun Anda untuk melanjutkan.', 'Once disabled, sign in only requires your password. Confirm your account password to continue.') }}</p>
                <p v-else-if="action === 'regenerate'">{{ t('Kode lama tidak dapat dipakai setelah kode baru dibuat. Konfirmasikan kata sandi Anda.', 'Old codes will stop working after new codes are generated. Confirm your password.') }}</p>
                <p v-else>{{ t('Konfirmasikan kata sandi akun Anda untuk mengelola autentikasi dua faktor.', 'Confirm your account password to manage two-factor authentication.') }}</p>
                <VTextField v-model="password" :label="t('Konfirmasi kata sandi', 'Confirm password')" type="password" autocomplete="current-password" required :disabled="busy" hide-details />
            </template>
            <div class="dialog-actions justify-end mt-2"><VBtn variant="text" :disabled="busy" @click="close">{{ t('Batal', 'Cancel') }}</VBtn><VBtn type="submit" :color="action === 'disable' || action === 'cancel' ? 'error' : 'primary'" :loading="busy">{{ step === 'setup' ? t('Verifikasi dan aktifkan', 'Verify and enable') : action === 'disable' ? t('Nonaktifkan 2FA', 'Disable 2FA') : t('Lanjutkan', 'Continue') }}</VBtn></div>
        </form>
    </FormDialog>
</template>

<style scoped>
.qr-code{padding:12px;background:white;border-radius:12px;max-width:100%}.qr-code :deep(svg){display:block;width:200px;height:200px;max-width:100%}.recovery-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.recovery-grid code{padding:12px;background:rgba(var(--v-theme-on-surface),.04);border-radius:8px;overflow-wrap:anywhere;text-align:center}@media(max-width:420px){.recovery-grid{grid-template-columns:1fr}}
</style>
