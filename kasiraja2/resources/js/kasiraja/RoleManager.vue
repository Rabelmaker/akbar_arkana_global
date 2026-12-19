<script setup lang="ts">
import { apiFetch } from './http';

import { onMounted, ref, watch, computed } from 'vue';
import {useMerchantContext} from './merchantContext';
import RolePreview from './RolePreview.vue';
import { usePreferences } from './preferences';
import FormDialog from './materialize/FormDialog.vue';

interface Role {
    id: number;
    name: string;
    permissions: string[];
    editable: boolean;
}

const { t } = usePreferences();
const context=useMerchantContext();const can=(action:string)=>context.context?.permissions.includes('roles.'+action)||context.context?.permissions.includes('roles.manage');
const emit=defineEmits<{changed:[]}>();
const groups=ref<Record<string,{label:string;label_en:string;actions:string[]}>>({});
const actionLabels:Record<string,[string,string]>={view:['Lihat','View'],create:['Tambah','Create'],update:['Ubah','Edit'],delete:['Hapus / arsip','Delete / archive'],import:['Impor','Import'],export:['Ekspor','Export'],pay:['Terima pembayaran','Take payment'],cancel:['Batalkan','Cancel'],refund:['Refund','Refund'],split:['Bagi tagihan','Split bill'],verify:['Verifikasi pembayaran','Verify payment'],accept:['Terima pesanan','Accept order'],reject:['Tolak pesanan','Reject order'],close:['Tutup shift','Close shift'],restore:['Pulihkan','Restore'],redeem:['Tukar hadiah','Redeem reward'],adjust:['Koreksi poin','Adjust points'],revoke:['Batalkan hadiah','Cancel reward'],settings:['Atur program','Configure program']};
function toggleGroup(key:string,value:boolean){const list=groups.value[key]!.actions.map(a=>key+'.'+a).filter(p=>allowed.value.includes(p));permissions.value=value?[...new Set([...permissions.value,...list])]:permissions.value.filter(p=>!list.includes(p));}
const labels: Record<string, [string, string]> = {
    'merchant.view': ['Lihat dasbor toko', 'View store dashboard'],
    'merchant.settings.manage': ['Kelola pengaturan merchant', 'Manage merchant settings'],
    'roles.manage': ['Kelola peran', 'Manage roles'],
    'staff.manage': ['Kelola staf', 'Manage staff'],
    'catalog.manage': ['Kelola katalog', 'Manage catalog'],
    'products.categories.manage': ['Kelola kategori produk', 'Manage product categories'],
    'pos.use': ['Operasikan kasir', 'Operate POS'],
};
const roles = ref<Role[]>([]);
const allowed = ref<string[]>([]);
const preview = ref(false);
const busy = ref(false);
const error = ref('');
const dialogError = ref('');
const dialogOpen = ref(false);
const permissionSearch=ref('');
const visibleGroups=computed(()=>Object.fromEntries(Object.entries(groups.value).filter(([key])=>key!=='customer_orders').filter(([,g])=>t(g.label,g.label_en).toLocaleLowerCase().includes((permissionSearch.value??'').trim().toLocaleLowerCase()))));
const mode = ref<'view' | 'edit' | 'delete'>('view');
const selected = ref<Role>();
const name = ref('');
const permissions = ref<string[]>([]);

async function api(path = '', method = 'GET', body?: object) {
    return apiFetch('/api/v1/merchant-roles' + path, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
        },
        body: body ? JSON.stringify(body) : undefined,
    });
}

async function load() {
    busy.value = true;
    error.value = '';
    try {
        const response = await api();
        if (response.status === 401) {
            preview.value = true;
            return;
        }
        if (response.status === 403) {
            error.value = t('Anda tidak memiliki akses untuk mengelola peran merchant ini.', 'You do not have access to manage roles for this merchant.');
            return;
        }
        if (!response.ok) throw new Error('Role list failed');
        const data = await response.json();
        roles.value = data.roles;
        allowed.value = data.permissions;groups.value=data.permission_groups;for(const [key,group] of Object.entries(groups.value))for(const a of group.actions)labels[key+'.'+a]=[group.label+' · '+(actionLabels[a]?.[0]??a),group.label_en+' · '+(actionLabels[a]?.[1]??a)];
    } catch {
        error.value = t('Daftar peran gagal dimuat.', 'Could not load roles.');
    } finally {
        busy.value = false;
    }
}

function open(action: typeof mode.value, role?: Role) {
    mode.value = action;permissionSearch.value='';
    selected.value = role;
    name.value = role?.name ?? '';
    permissions.value = [...(role?.permissions ?? [])];
    dialogError.value = '';
    dialogOpen.value = true;
}

async function save() {
    if (busy.value) return;
    if (mode.value === 'view') {
        dialogOpen.value = false;
        return;
    }

    busy.value = true;
    dialogError.value = '';
    try {
        const path = selected.value ? '/' + selected.value.id : '';
        const method = mode.value === 'delete' ? 'DELETE' : selected.value ? 'PUT' : 'POST';
        const response = await api(path, method, method === 'DELETE' ? undefined : { name: name.value, permissions: permissions.value });
        if (!response.ok) {
            const body = await response.json().catch(() => ({}));
            dialogError.value = response.status === 409
                ? t('Peran masih digunakan oleh pengguna.', 'The role is still assigned to a user.')
                : body.message || t('Perubahan gagal disimpan.', 'Could not save changes.');
            return;
        }
        dialogOpen.value = false;
        await load();emit('changed');
    } catch {
        dialogError.value = t('Koneksi gagal.', 'Connection failed.');
    } finally {
        busy.value = false;
    }
}
watch(permissions,value=>{if(mode.value!=='edit')return;const extra=Object.entries(groups.value).filter(([key,g])=>g.actions.some(a=>a!=='view'&&value.includes(key+'.'+a))&&allowed.value.includes(key+'.view')&&!value.includes(key+'.view')).map(([key])=>key+'.view');if(extra.length)permissions.value=[...value,...extra];});
onMounted(() => void load());
</script>

<template>
    <RolePreview v-if="preview" />
    <template v-else>
        <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
        <template v-else>
            <VProgressLinear v-if="busy" indeterminate :aria-label="$ui('Memuat peran')" class="mb-6" />
            <div class="d-flex justify-end mb-6"><VBtn v-if="allowed.length && can('create')" prepend-icon="ri-add-line" @click="open('edit')">{{ t('Tambah peran', 'Add role') }}</VBtn></div>
            <VRow :aria-busy="busy">
                <VCol v-for="role in roles" :key="role.id" cols="12" md="6" xl="4">
                    <VCard>
                        <VCardText>
                            <div class="d-flex align-center justify-space-between ga-3 mb-4"><span class="text-body-2 text-medium-emphasis">{{ $number(role.permissions.length) }} {{ t('izin', 'permissions') }}</span><VAvatar color="primary" variant="tonal" size="38"><VIcon icon="ri-shield-user-line" /></VAvatar></div>
                            <h2 class="text-h5 mb-3">{{ role.name }}</h2>
                            <div class="d-flex align-center flex-wrap ga-1">
                                <VBtn variant="text" size="small" @click="open('view', role)">{{ t('Lihat izin', 'View permissions') }}</VBtn>
                                <VSpacer />
                                <VBtn v-if="role.editable && can('update')" icon="ri-edit-box-line" variant="text" color="secondary" size="small" :aria-label="t('Ubah', 'Edit')" @click="open('edit', role)" />
                                <VBtn v-if="role.editable && can('delete')" icon="ri-delete-bin-line" variant="text" color="error" size="small" :aria-label="t('Hapus', 'Delete')" @click="open('delete', role)" />
                            </div>
                        </VCardText>
                    </VCard>
                </VCol>
            </VRow>
        </template>
        <FormDialog v-model="dialogOpen" :title="selected?.name ?? t('Tambah peran', 'Add role')" :busy="busy" :width="900">
            <form @submit.prevent="save">
                <VAlert v-if="dialogError" type="error" variant="tonal" class="mb-6" role="alert">{{ dialogError }}</VAlert>
                <VAlert v-if="mode === 'delete'" type="warning" variant="tonal" class="mb-6">{{ t('Hapus peran ini dari merchant aktif?', 'Delete this role from the active merchant?') }}</VAlert>
                <template v-else-if="mode === 'edit'">
                    <VTextField v-model="name" :label="t('Nama peran', 'Role name')" maxlength="80" required class="mb-6" />
                    <h3 class="text-subtitle-1 mb-3">{{ t('Izin', 'Permissions') }}</h3>
                    <div class="d-flex flex-wrap ga-4 mb-6"><VCheckbox v-for="permission in allowed.filter(p=>['merchant.view','pos.use'].includes(p))" :key="permission" v-model="permissions" :value="permission" :label="permission==='pos.use'?t('Gunakan kasir','Use POS'):t('Lihat dasbor toko','View store dashboard')" hide-details /></div><VTextField v-model="permissionSearch" :label="t('Cari fitur','Find a feature')" prepend-inner-icon="ri-search-line" clearable class="mb-5" @click:clear="permissionSearch=''" /><VSheet v-for="(group,key) in visibleGroups" :key="key" border rounded class="pa-4 mb-4"><div class="d-flex justify-space-between align-center ga-3 mb-3"><h4 class="text-subtitle-1">{{t(group.label,group.label_en)}}</h4><VBtn size="x-small" variant="text" @click="toggleGroup(String(key),!group.actions.every(a=>permissions.includes(key+'.'+a)))">{{t('Pilih semua','Select all')}}</VBtn></div><div class="permission-actions"><VCheckbox v-for="action in group.actions.filter(a=>allowed.includes(key+'.'+a))" :key="action" v-model="permissions" :value="key+'.'+action" :label="actionLabels[action]?t(...actionLabels[action]):action" hide-details /></div></VSheet>
                </template>
                <VList v-else class="pa-0">
                    <VListItem v-for="permission in permissions" :key="permission" :title="labels[permission] ? t(...labels[permission]) : permission" prepend-icon="ri-check-line" />
                    <VListItem v-if="!permissions.length" :title="t('Belum ada izin.', 'No permissions yet.')" />
                </VList>
                <div class="dialog-actions mt-6">
                    <VBtn type="submit" :color="mode === 'delete' ? 'error' : 'primary'" :loading="busy">{{ mode === 'delete' ? t('Hapus', 'Delete') : mode === 'view' ? t('Tutup', 'Close') : t('Simpan', 'Save') }}</VBtn>
                    <VBtn v-if="mode !== 'view'" variant="tonal" color="secondary" :disabled="busy" @click="dialogOpen = false">{{ t('Batal', 'Cancel') }}</VBtn>
                </div>
            </form>
        </FormDialog>
    </template>
</template>



<style scoped>.permission-actions :deep(.v-label){white-space:normal;line-height:1.4}.permission-actions{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px 16px}@media(max-width:767px){.permission-actions{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:399px){.permission-actions{grid-template-columns:1fr}}</style>
