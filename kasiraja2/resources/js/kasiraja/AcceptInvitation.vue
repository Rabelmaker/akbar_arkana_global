<script setup lang="ts">
import { apiFetch } from './http';

import { onMounted, ref } from 'vue';
import Brand from './Brand.vue';
import { usePreferences } from './preferences';

const { t } = usePreferences();
const fragment = location.hash.slice(1);
if (/^[A-Za-z0-9]{64}$/.test(fragment)) {
    sessionStorage.setItem('kasiraja.invitation', fragment);
}
if (location.hash) history.replaceState(history.state, '', '/invite');
const token = sessionStorage.getItem('kasiraja.invitation');
const authenticated = ref<boolean>();
const busy = ref(false);
const error = ref('');

onMounted(async () => {
    if (!token) return;
    try {
        const response = await apiFetch('/api/v1/session', { headers: { Accept: 'application/json' } });
        authenticated.value = response.ok;
    } catch {
        error.value = t('Koneksi gagal. Muat ulang halaman.', 'Connection failed. Reload the page.');
    }
});

async function accept() {
    busy.value = true;
    error.value = '';
    try {
        const response = await apiFetch('/api/v1/merchant-invitations/accept', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
            },
            body: JSON.stringify({ token }),
        });
        if (response.ok) {
            sessionStorage.removeItem('kasiraja.invitation');
            location.assign('/dashboard');
            return;
        }
        if (response.status === 401) {
            authenticated.value = false;
            return;
        }
        const detail = await response.json().catch(() => ({}));
        if (detail.code === 'tenant_user_quota_reached' || detail.code === 'staff_invitation_unavailable') {
            error.value = t('Paket merchant atau kuota pengguna belum memungkinkan Anda bergabung. Hubungi pengundang.', 'The merchant plan or user quota does not allow you to join yet. Contact the inviter.');
            return;
        }
        error.value = response.status === 410
            ? t('Undangan sudah digunakan atau kedaluwarsa.', 'This invitation was used or has expired.')
            : t('Undangan tidak dapat diterima. Periksa email akun atau hubungi pengundang.', 'Could not accept the invitation. Check your account email or contact the inviter.');
    } catch {
        error.value = t('Koneksi gagal. Coba lagi.', 'Connection failed. Try again.');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <main class="auth-basic">
        <VCard width="480" max-width="100%">
            <VCardText class="pa-8">
                <div class="d-flex justify-center mb-6"><Brand /></div>
                <h1 class="text-h5 mb-6">{{ t('Undangan merchant', 'Merchant invitation') }}</h1>
                <p v-if="!token" class="text-body-1">{{ t('Buka tautan undangan yang dibagikan Admin.', 'Open the invitation link shared by your admin.') }}</p>
                <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
                <VBtn v-if="token && authenticated" :loading="busy" @click="accept">{{ t('Terima undangan', 'Accept invitation') }}</VBtn>
                <template v-if="token && authenticated === false">
                    <p class="text-body-1 mb-6">{{ t('Masuk atau buat akun dengan alamat email yang diundang.', 'Sign in or register with the invited email address.') }}</p>
                    <div class="d-flex flex-wrap ga-3"><VBtn to="/login">{{ t('Masuk', 'Sign in') }}</VBtn><VBtn variant="tonal" color="secondary" to="/register">{{ t('Buat akun', 'Create account') }}</VBtn></div>
                </template>
            </VCardText>
        </VCard>
    </main>
</template>


