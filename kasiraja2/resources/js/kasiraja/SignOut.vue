<script setup lang="ts">
import { apiFetch } from './http';

import { usePreferences } from './preferences';
import { notify } from './alerts';
import { ref } from 'vue';
const busy = ref(false);

const { t } = usePreferences();
async function signOut() {
    if (busy.value) return;
    busy.value = true;
    try {
    const response = await apiFetch('/logout', {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
        },
    });
    if (response.ok) location.assign('/login');
    else await notify('error', 'Tidak dapat keluar. Coba lagi.');
    } catch { await notify('error', 'Koneksi gagal. Coba lagi.'); }
    finally { busy.value = false; }
}
</script>

<template>
    <VListItem color="error" class="text-error" :disabled="busy" prepend-icon="ri-logout-box-r-line" :title="t('Keluar', 'Sign out')" @click="signOut" />
</template>
