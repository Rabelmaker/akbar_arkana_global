<script setup lang="ts">
import { apiFetch } from './http';

import { ref } from 'vue';
import Brand from './Brand.vue';
import { usePreferences } from './preferences';

const preferences = usePreferences();
const { t } = preferences;
const firstGuide=ref(sessionStorage.getItem('kasiraja.skip-store-setup')!=='1');const setupStep=ref(0);const setupCopy=[['Selamat datang di rejify','Mulai dari nama bisnis dan toko pertama Anda. Isi form dengan data toko sebenarnya.'],['Pilih waktu dan buat toko','Zona waktu menentukan tanggal laporan toko. Kode referral opsional. Tekan Buat toko setelah data benar; tur penggunaan fitur berlanjut sesudah toko siap.']];function focusStore(){document.querySelector<HTMLInputElement>('input[name=tenant_name]')?.focus();}
function skipSetup(){firstGuide.value=false;sessionStorage.setItem('kasiraja.skip-store-setup','1');}
const busy = ref(false);
const error = ref('');

async function submit(event: SubmitEvent) {
    const form = event.currentTarget as HTMLFormElement;
    busy.value = true;
    error.value = '';
    try {
        const response = await apiFetch('/api/v1/onboarding', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
            },
            body: JSON.stringify({ ...Object.fromEntries(new FormData(form)), locale: preferences.locale }),
        });

        if (response.ok || response.status === 409) {
            if(firstGuide.value)sessionStorage.setItem('kasiraja.start-guide','1'); location.assign('/dashboard');
            return;
        }

        const result = await response.json().catch(() => ({}));
        error.value = Object.values(result.errors ?? {}).flat().join(' ') || result.message || t('Penyimpanan gagal. Coba lagi.', 'Could not save. Please try again.');
    } catch {
        error.value = t('Koneksi gagal. Coba lagi.', 'Connection failed. Please try again.');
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
                <h1 class="text-h5 mb-3">{{ t('Siapkan bisnis Anda', 'Set up your business') }}</h1>
                <p class="text-body-1 text-medium-emphasis mb-6">{{ t('Masukkan nama bisnis dan toko pertama.', 'Enter your business name and first store.') }}</p>
                <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
                <form @submit.prevent="submit" :class="{'setup-form-highlight':firstGuide}">
                    <VTextField name="tenant_name" :label="t('Nama bisnis', 'Business name')" maxlength="120" required class="mb-6" />
                    <VTextField name="merchant_name" :label="t('Nama toko', 'Store name')" maxlength="120" required class="mb-6" />
                    <VSelect name="timezone" :label="t('Zona waktu', 'Timezone')" model-value="Asia/Jakarta" :items="$uiOptions(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'])" class="mb-6" />
                    <VTextField name="referral_code" :label="t('Kode referral (opsional)', 'Referral code (optional)')" maxlength="32" class="mb-6" />
                    <VBtn type="submit" block :loading="busy">{{ t('Buat toko', 'Create store') }}</VBtn>
                </form>
            </VCardText>
        </VCard>
    <aside v-if="firstGuide" class="setup-coach" role="region" :aria-label="$ui('Tur pembuatan toko')"><div class="d-flex justify-space-between"><small>{{$ui("LANGKAH AWAL ·")}} {{setupStep+1}} / 2</small><VBtn icon="ri-close-line" size="x-small" variant="text" :aria-label="$ui('Lewati tur awal')" @click="skipSetup"/></div><h2>{{setupCopy[setupStep]?.[0]}}</h2><p>{{setupCopy[setupStep]?.[1]}}</p><div class="d-flex justify-space-between ga-3"><VBtn size="small" variant="text" @click="skipSetup">{{$ui("Lewati tur")}}</VBtn><VBtn v-if="setupStep===0" size="small" @click="setupStep=1">{{$ui("Lanjut")}}</VBtn><VBtn v-else size="small" variant="tonal" @click="focusStore">{{$ui("Isi form toko")}}</VBtn></div></aside>
    </main>
</template>


<style scoped>.setup-coach{position:fixed;right:20px;bottom:20px;width:350px;max-width:calc(100vw - 28px);padding:22px;background:rgb(var(--v-theme-surface));border:1px solid rgba(var(--v-theme-primary),.4);box-shadow:0 10px 35px rgba(0,0,0,.15);border-radius:16px;z-index:2300}.setup-coach h2{font-size:18px;margin:12px 0}.setup-coach p{font-size:13px;line-height:1.7;margin-bottom:18px}.setup-form-highlight{outline:2px solid rgba(var(--v-theme-primary),.4);outline-offset:8px;border-radius:8px}@media(max-width:599px){.auth-basic{padding-bottom:300px}.setup-coach{right:14px;bottom:12px}}</style>