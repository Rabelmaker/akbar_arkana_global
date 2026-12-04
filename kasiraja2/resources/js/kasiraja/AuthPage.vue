<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Brand from './Brand.vue';
import Preferences from './Preferences.vue';
import { usePreferences } from './preferences';

const route = useRoute();
const router = useRouter();
const { t } = usePreferences();
const registration = computed(() => route.path === '/register');
const forgot = computed(() => route.path === '/forgot-password');
const reset = computed(() => route.path.startsWith('/reset-password/'));
const kind = computed(() => registration.value ? 'register' : 'login');
const title = computed(() => {
    if (registration.value) return t('Buat akun KasirAja', 'Create your KasirAja account');
    if (forgot.value) return t('Lupa kata sandi?', 'Forgot your password?');
    if (reset.value) return t('Atur ulang kata sandi', 'Reset your password');
    return t('Masuk ke KasirAja', 'Sign in to KasirAja');
});
const busy = ref(false);
const error = ref('');
const notice = ref('');

async function submit(event: SubmitEvent) {
    const form = event.currentTarget as HTMLFormElement;
    const data = Object.fromEntries(new FormData(form));
    const endpoint = reset.value ? '/reset-password' : route.path;
    busy.value = true;
    error.value = '';
    notice.value = '';
    try {
        const response = await fetch(endpoint, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
            },
            body: JSON.stringify(data),
        });
        if (!response.ok) {
            const body = await response.json().catch(() => ({}));
            error.value = body.message ?? t('Permintaan gagal. Coba lagi.', 'The request failed. Please try again.');
            return;
        }
        if (forgot.value) {
            notice.value = t('Periksa email Anda untuk tautan pengaturan ulang.', 'Check your email for the reset link.');
        } else if (reset.value) {
            await router.push('/login');
        } else {
            location.assign(sessionStorage.getItem('kasiraja.invitation') ? '/invite' : '/onboarding');
        }
    } catch {
        error.value = t('Koneksi gagal. Coba lagi.', 'Connection failed. Please try again.');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <main class="auth-cover">
        <div class="auth-cover-art">
            <div class="auth-cover-brand"><Brand /></div>
            <img v-for="style in ['light', 'dark']" :key="'mask-' + style" :class="'brand-' + style" :src="'/materialize/img/auth-v2-' + kind + '-mask-' + style + '.png'" alt="" class="auth-cover-mask" />
            <img v-for="style in ['light', 'dark']" :key="style" :class="'brand-' + style" :src="'/materialize/img/auth-v2-' + kind + '-illustration-' + style + '.png'" alt="" class="auth-illustration" />
        </div>
        <div class="auth-cover-form">
            <div class="auth-form-content">
                <div class="d-md-none mb-6"><Brand /></div>
                <Preferences class="mb-8" />
                <h1 class="text-h4 mb-6">{{ title }}</h1>
                <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
                <VAlert v-if="notice" type="success" variant="tonal" class="mb-6" role="status">{{ notice }}</VAlert>
                <form class="mb-6" @submit.prevent="submit">
                    <input v-if="reset" type="hidden" name="token" :value="route.params.token" />
                    <VTextField v-if="registration" name="name" :label="t('Nama', 'Name')" required autocomplete="name" class="mb-6" />
                    <VTextField name="email" label="Email" type="email" :model-value="String(route.query.email ?? '')" required autocomplete="email" class="mb-6" />
                    <VTextField v-if="!forgot" name="password" :label="t('Kata sandi', 'Password')" type="password" required :autocomplete="registration || reset ? 'new-password' : 'current-password'" class="mb-6" />
                    <VTextField v-if="registration || reset" name="password_confirmation" :label="t('Konfirmasi kata sandi', 'Confirm password')" type="password" required autocomplete="new-password" class="mb-6" />
                    <div v-if="!registration && !forgot && !reset" class="text-end mb-6"><RouterLink to="/forgot-password" class="text-primary text-decoration-none text-body-2">{{ t('Lupa kata sandi?', 'Forgot password?') }}</RouterLink></div>
                    <VBtn type="submit" block :loading="busy">{{ forgot ? t('Kirim tautan', 'Send link') : title }}</VBtn>
                </form>
                <div class="text-center"><RouterLink :to="registration || forgot || reset ? '/login' : '/register'" class="text-primary text-decoration-none text-body-1">{{ registration || forgot || reset ? t('Kembali ke login', 'Back to sign in') : t('Buat akun', 'Create an account') }}</RouterLink></div>
            </div>
        </div>
    </main>
</template>


