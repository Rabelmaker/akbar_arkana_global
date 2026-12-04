<script setup lang="ts">
import { computed, ref } from 'vue';
import { usePreferences } from './preferences';
import FormDialog from './materialize/FormDialog.vue';
const { t } = usePreferences();
const roles = [
    { names: ['Pemilik merchant', 'Merchant owner'], users: 3, access: ['catalog', 'sales', 'reports', 'roles'] },
    { names: ['Manajer', 'Manager'], users: 2, access: ['catalog', 'sales', 'reports'] },
    { names: ['Kasir', 'Cashier'], users: 5, access: ['sales'] },
];
const permissions = [
    ['catalog', 'Kelola katalog', 'Manage catalog'],
    ['sales', 'Operasikan kasir', 'Operate POS'],
    ['reports', 'Lihat laporan', 'View reports'],
    ['roles', 'Kelola peran', 'Manage roles'],
];
const dialogOpen = ref(false);
const selected = ref<(typeof roles)[number]>();
const roleName = computed(() => selected.value ? t(selected.value.names[0], selected.value.names[1]) : '');
function viewRole(role: (typeof roles)[number]) {
    selected.value = role;
    dialogOpen.value = true;
}
</script>

<template>
    <VRow>
        <VCol v-for="role in roles" :key="role.names[0]" cols="12" md="4">
            <VCard><VCardText>
                <div class="d-flex justify-space-between align-center mb-6"><span class="text-body-2 text-medium-emphasis">{{ role.users }} {{ t('pengguna', 'users') }}</span><VAvatar color="primary" variant="tonal" size="38"><VIcon icon="ri-shield-user-line" /></VAvatar></div>
                <h2 class="text-h5 mb-3">{{ t(role.names[0], role.names[1]) }}</h2>
                <VBtn variant="text" size="small" @click="viewRole(role)">{{ t('Lihat izin', 'View permissions') }}</VBtn>
            </VCardText></VCard>
        </VCol>
    </VRow>
    <VCard class="mt-6">
        <VCardTitle>{{ t('Pengguna dan peran', 'Users and roles') }}</VCardTitle>
        <VTable><thead><tr><th scope="col">{{ t('Pengguna', 'User') }}</th><th scope="col">{{ t('Peran', 'Role') }}</th></tr></thead>
            <tbody><tr v-for="(role, index) in roles" :key="role.names[0]"><td>{{ ['Ayu', 'Bagas', 'Citra'][index] }}</td><td>{{ t(role.names[0], role.names[1]) }}</td></tr></tbody>
        </VTable>
    </VCard>
    <FormDialog v-model="dialogOpen" :title="roleName">
        <VList class="pa-0">
            <VListItem v-for="[key, id, en] in permissions" :key="key" :title="t(id, en)" :subtitle="selected?.access.includes(key) ? t('Diizinkan', 'Allowed') : t('Dibatasi', 'Restricted')" :prepend-icon="selected?.access.includes(key) ? 'ri-check-line' : 'ri-lock-line'" />
        </VList>
        <VBtn class="mt-6" @click="dialogOpen = false">{{ t('Tutup', 'Close') }}</VBtn>
    </FormDialog>
</template>


