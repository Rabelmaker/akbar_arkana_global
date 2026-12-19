<script setup lang="ts">
import { apiFetch } from './http';

import { useArrayPagination } from './useArrayPagination';
import ListPagination from './ListPagination.vue';
import { onMounted, ref } from 'vue';
import {useMerchantContext} from './merchantContext';
import { usePreferences } from './preferences';
import FormDialog from './materialize/FormDialog.vue';

type Role = { id: number; name: string };
type Member = { id: number; name: string; email: string; roles: Role[]; editable: boolean };
const props = defineProps<{ roles: Role[] }>();
const { t } = usePreferences();
const context=useMerchantContext();const can=(action:string)=>context.context?.permissions.includes('staff.'+action)||context.context?.permissions.includes('staff.manage');
const editName=ref(''),editEmail=ref(''),password=ref(''),passwordConfirmation=ref('');
const members = ref<Member[]>([]);
const selected = ref<Member>();
const roleId = ref<number>();
const removing = ref(false);
const busy = ref(false);
const error = ref('');
const modalError = ref('');
const dialogOpen = ref(false);
const endpoint = '/api/v1/merchant-members';

async function load() {
    busy.value = true;
    error.value = '';
    try {
        const response = await apiFetch(endpoint, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error();
        members.value = (await response.json()).members;
    } catch {
        error.value = t('Daftar anggota gagal dimuat.', 'Could not load members.');
    } finally {
        busy.value = false;
    }
}

function open(member: Member, remove: boolean) {
    selected.value = member;editName.value=member.name;editEmail.value=member.email;password.value=passwordConfirmation.value='';
    removing.value = remove;
    modalError.value = '';
    roleId.value = props.roles.find((role) => member.roles.some((current) => role.id === current.id))?.id ?? props.roles[0]?.id;
    dialogOpen.value = true;
}

async function save() {
    if (!selected.value || busy.value) return;
    busy.value = true;
    modalError.value = '';
    try {
        const response = await apiFetch(endpoint + '/' + selected.value.id, {
            method: removing.value ? 'DELETE' : 'PUT',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
            },
            body: removing.value ? undefined : JSON.stringify({role_id:roleId.value,name:editName.value,email:editEmail.value,...(password.value?{password:password.value,password_confirmation:passwordConfirmation.value}:{})}),
        });
        if (!response.ok) throw new Error();
        dialogOpen.value = false;password.value=passwordConfirmation.value='';
        await load();
    } catch {
        modalError.value = t('Perubahan akses gagal disimpan.', 'Could not save access changes.');
    } finally {
        busy.value = false;
    }
}

onMounted(() => void load());
const { listRows, listPage, listLast, listSize } = useArrayPagination(members);
</script>

<template>
    <VCard class="mt-6" :aria-busy="busy">
        <VCardTitle>{{ t('Daftar akun staf', 'Staff accounts') }}</VCardTitle>
        <VAlert v-if="error" type="error" variant="tonal" class="mx-6 mb-6" role="alert">{{ error }}</VAlert>
        <VProgressLinear v-if="busy" indeterminate />
        <VTable v-if="!error" class="d-none d-md-block">
            <thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th><th scope="col">{{ t('Nama', 'Name') }}</th><th scope="col">{{$ui("Email")}}</th><th scope="col">{{ t('Peran', 'Roles') }}</th><th scope="col" class="text-end">{{ t('Tindakan', 'Actions') }}</th></tr></thead>
            <tbody><tr v-for="(member, rowIndex) in listRows" :key="member.id"><td class="row-number">{{ $number((listPage - 1) * listSize + rowIndex + 1) }}</td>
                <td><div class="d-flex align-center ga-3"><VAvatar color="primary" variant="tonal" size="34">{{ member.name.slice(0, 1).toUpperCase() }}</VAvatar><span class="font-weight-medium">{{ member.name }}</span></div></td>
                <td>{{ member.email }}</td><td><VChip v-for="role in member.roles" :key="role.id" color="secondary" size="small" label class="mr-1">{{ role.name }}</VChip></td>
                <td class="text-end">
                    <template v-if="member.editable"><VBtn v-if="can('update')" icon="ri-user-settings-line" variant="text" color="secondary" size="small" :aria-label="t('Ubah akun staf', 'Edit staff account')" :disabled="busy || !roles.length" @click="open(member, false)" /><VBtn v-if="can('delete')" icon="ri-user-unfollow-line" variant="text" color="error" size="small" :aria-label="t('Cabut akses', 'Revoke access')" :disabled="busy" @click="open(member, true)" /></template>
                    <span v-else class="text-body-2 text-medium-emphasis">{{ t('Dilindungi', 'Protected') }}</span>
                </td>
            </tr></tbody>
        </VTable>
        <VExpansionPanels variant="accordion" class="d-md-none">
            <VExpansionPanel v-for="(member, rowIndex) in listRows" :key="member.id" elevation="0">
                <VExpansionPanelTitle><span class="row-number mr-3">{{ $number((listPage - 1) * listSize + rowIndex + 1) }}.</span>{{ member.name }}</VExpansionPanelTitle>
                <VExpansionPanelText>
                    <dl class="record-details"><dt>{{$ui("Email")}}</dt><dd>{{ member.email }}</dd><dt>{{$ui("Peran")}}</dt><dd>{{ member.roles.map(role => role.name).join(', ') }}</dd></dl>
                    <div v-if="member.editable" class="d-flex flex-wrap ga-3 mt-4"><VBtn v-if="can('update')" variant="tonal" size="small" :disabled="busy || !roles.length" @click="open(member, false)">{{ t('Ubah akun staf', 'Edit staff account') }}</VBtn><VBtn v-if="can('delete')" variant="text" color="error" size="small" :disabled="busy" @click="open(member, true)">{{ t('Cabut akses', 'Revoke access') }}</VBtn></div>
                    <p v-else class="text-body-2 text-medium-emphasis mt-4">{{ t('Dilindungi', 'Protected') }}</p>
                </VExpansionPanelText>
            </VExpansionPanel>
        </VExpansionPanels>
        <ListPagination v-model:page-size="listSize" v-model="listPage" :length="listLast" :disabled="busy" />
        <p v-if="!busy && !members.length && !error" class="list-empty" role="status">{{$ui("Belum ada anggota.")}}</p>
    </VCard>
    <FormDialog v-model="dialogOpen" :title="removing ? t('Cabut akses', 'Revoke access') : t('Ubah akun staf', 'Edit staff account')" :busy="busy">
        <form @submit.prevent="save"><template v-if="!removing"><VTextField v-model="editName" :label="t('Nama staf','Staff name')" required maxlength="150" class="mb-5" /><VTextField v-model="editEmail" :label="$ui('Email')" type="email" required class="mb-5" /><VTextField v-model="password" :label="t('Kata sandi baru (opsional)','New password (optional)')" type="password" autocomplete="new-password" class="mb-5" /><VTextField v-if="password" v-model="passwordConfirmation" :label="t('Konfirmasi kata sandi','Confirm password')" type="password" autocomplete="new-password" required class="mb-5" /></template>
            <p class="text-body-1 mb-6">{{ selected?.name }} <span class="text-medium-emphasis">({{ selected?.email }})</span></p>
            <VAlert v-if="modalError" type="error" variant="tonal" class="mb-6" role="alert">{{ modalError }}</VAlert>
            <VAlert v-if="removing" type="warning" variant="tonal" class="mb-6">{{ t('Anggota akan kehilangan akses ke merchant ini.', 'The member will lose access to this merchant.') }}</VAlert>
            <VSelect v-else v-model="roleId" :label="t('Peran baru', 'New role')" :items="$uiOptions(roles)" item-title="name" item-value="id" required class="mb-6" />
            <div class="dialog-actions"><VBtn type="submit" :color="removing ? 'error' : 'primary'" :loading="busy">{{ removing ? t('Cabut akses', 'Revoke access') : t('Simpan', 'Save') }}</VBtn><VBtn variant="tonal" color="secondary" :disabled="busy" @click="dialogOpen = false">{{ t('Batal', 'Cancel') }}</VBtn></div>
        </form>
    </FormDialog>
</template>


