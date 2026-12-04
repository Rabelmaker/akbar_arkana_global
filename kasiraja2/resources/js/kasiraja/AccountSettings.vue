<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { VCardItem, VTabs, VTab } from 'vuetify/components';
import { useRoute } from 'vue-router';
import Preferences from './Preferences.vue';
import { useAccount } from './account';
import { notify, confirmDelete } from './alerts';
const route = useRoute(), account = useAccount();
const active = computed(() => route.path.endsWith('/profile') ? 'profile' : route.path.endsWith('/appearance') ? 'appearance' : 'security');
const user = ref({ name: '', email: '' }), busy = ref(false), loading = ref(true), failed = ref(false);
const errors = ref<Record<string, string[]>>({});
const initials = computed(() => account.user?.name.split(' ').filter(Boolean).slice(0, 2).map(word => word[0]).join('').toUpperCase());
async function load() {
    loading.value = true; failed.value = false;
    try { await account.load(); user.value = { name: account.user!.name, email: account.user!.email }; }
    catch (e) { failed.value = true; await notify('error', (e as Error).message); }
    finally { loading.value = false; }
}
async function save(event: SubmitEvent, remove = false) {
    if (busy.value || loading.value) return;
    const form = event.currentTarget as HTMLFormElement;
    const body = Object.fromEntries(new FormData(form));
    if (remove && !await confirmDelete('Akun akan dihapus permanen. Lanjutkan?')) return;
    busy.value = true; errors.value = {};
    try {
        const response = await fetch(active.value === 'profile' ? '/settings/profile' : '/settings/password', {
            method: remove ? 'DELETE' : active.value === 'profile' ? 'PATCH' : 'PUT', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' }, body: JSON.stringify(body),
        });
        if (!response.ok) { const data = await response.json().catch(() => ({})); errors.value = data.errors ?? {}; throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Perubahan gagal disimpan.'); }
        if (remove) { await notify('success', 'Akun berhasil dihapus.'); location.assign('/login'); return; }
        if (active.value === 'profile') { account.user = await response.json(); user.value = { name: account.user!.name, email: account.user!.email }; }
        else form.reset();
        await notify('success', 'Perubahan berhasil disimpan.');
    } catch (e) { await notify('error', (e as Error).message); }
    finally { busy.value = false; }
}
onMounted(load);
</script>
<template>
    <div class="page-heading"><div><h1 class="text-h4">Profil saya</h1><p class="text-body-2 text-medium-emphasis mt-1">Kelola identitas dan keamanan akun Anda.</p></div></div>
    <VTabs :model-value="active" color="primary" class="mb-6" aria-label="Pengaturan akun"><VTab value="profile" to="/settings/profile" prepend-icon="ri-user-line">Profil</VTab><VTab value="security" to="/settings/security" prepend-icon="ri-lock-line">Keamanan</VTab><VTab value="appearance" to="/settings/appearance" prepend-icon="ri-palette-line">Tampilan</VTab></VTabs>
    <VProgressLinear v-if="loading" indeterminate aria-label="Memuat profil" />
    <VBtn v-if="failed" variant="tonal" @click="load">Muat ulang profil</VBtn>
    <VRow v-else-if="!loading"><VCol cols="12" md="4"><VCard><VCardText class="text-center py-8"><VAvatar size="72" color="primary" variant="tonal" class="mb-5"><span class="text-h4">{{ initials }}</span></VAvatar><h2 class="text-h5 mb-2 account-name">{{ account.user?.name }}</h2><p class="text-body-2 text-medium-emphasis account-name">{{ account.user?.email }}</p><VChip color="primary" variant="tonal" size="small" label>Akun Anda</VChip></VCardText></VCard></VCol>
    <VCol cols="12" md="8"><VCard><VCardItem :title="active === 'profile' ? 'Informasi pribadi' : active === 'security' ? 'Ubah kata sandi' : 'Preferensi tampilan'" /><VCardText><Preferences v-if="active === 'appearance'" /><form v-else @submit.prevent="save($event)"><VRow><template v-if="active === 'profile'"><VCol cols="12"><VTextField v-model="user.name" label="Nama lengkap" name="name" maxlength="255" autocomplete="name" required :disabled="busy" :error-messages="errors.name" /></VCol><VCol cols="12"><VTextField v-model="user.email" label="Email" name="email" type="email" autocomplete="email" required :disabled="busy" :error-messages="errors.email" /></VCol></template><template v-else><VCol cols="12"><VTextField name="current_password" label="Kata sandi saat ini" type="password" autocomplete="current-password" required :disabled="busy" :error-messages="errors.current_password" /></VCol><VCol cols="12" sm="6"><VTextField name="password" label="Kata sandi baru" type="password" autocomplete="new-password" required :disabled="busy" :error-messages="errors.password" /></VCol><VCol cols="12" sm="6"><VTextField name="password_confirmation" label="Konfirmasi kata sandi" type="password" autocomplete="new-password" required :disabled="busy" :error-messages="errors.password_confirmation" /></VCol></template><VCol cols="12" class="d-flex justify-end"><VBtn type="submit" prepend-icon="ri-save-line" :loading="busy">Simpan perubahan</VBtn></VCol></VRow></form></VCardText></VCard>
    <VCard v-if="active === 'profile'" class="mt-6" border><VCardItem title="Hapus akun" /><VCardText><p class="text-body-2 text-medium-emphasis mb-5">Penghapusan bersifat permanen. Akun pemilik bisnis yang masih terhubung ke toko dilindungi.</p><form @submit.prevent="save($event, true)"><VTextField name="password" label="Kata sandi untuk menghapus akun" type="password" autocomplete="current-password" required :disabled="busy" class="mb-5" /><div class="d-flex justify-end"><VBtn type="submit" color="error" variant="tonal" prepend-icon="ri-delete-bin-line" :disabled="busy">Hapus akun</VBtn></div></form></VCardText></VCard>
    </VCol></VRow>
</template>
<style scoped>.account-name { overflow-wrap: anywhere; }</style>
