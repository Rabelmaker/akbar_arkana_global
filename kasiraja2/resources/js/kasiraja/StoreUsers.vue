<script setup lang="ts">
import ActionIcon from './materialize/ActionIcon.vue'
import {ref,onMounted} from 'vue'
import {platformRequest} from './platformApi'
import ListPagination from './ListPagination.vue'
import PlatformProfile from './PlatformProfile.vue'
import FormDialog from './materialize/FormDialog.vue'
import {usePreferences} from './preferences'
const {t}=usePreferences()
const result=ref<any>({}),page=ref(1),size=ref(10),q=ref(''),status=ref('active'),busy=ref(false),error=ref(''),profile=ref<number>()
const target=ref<any>(),action=ref('suspend'),reason=ref(''),password=ref('')
async function load(n=1){busy.value=true;error.value='';page.value=n;try{result.value=await platformRequest('stores?'+new URLSearchParams({q:q.value,status:status.value,page:String(n),per_page:String(size.value)}))}catch(e){error.value=(e as Error).message}finally{busy.value=false}}
function choose(row:any,kind:string){target.value=row;action.value=kind;reason.value='';password.value=''}
async function save(){busy.value=true;try{await platformRequest('users/'+target.value.owner_id,'PUT',{action:action.value,reason:reason.value,password:password.value});target.value=null;await load(page.value)}catch(e){error.value=(e as Error).message}finally{busy.value=false;password.value=''}}
onMounted(()=>load())
</script>
<template>
<div class="page-heading"><div><h1 class="text-h4">{{t('Toko & pengguna','Stores & users')}}</h1><p class="mt-2 text-medium-emphasis">{{t('Satu admin pemilik untuk setiap toko. Kelola anggota melalui profil toko.','One owner administrator per store. Manage members in the store profile.')}}</p></div></div>
<VAlert v-if="error" type="error" variant="tonal" class="mb-5">{{error}}</VAlert>
<VCard><VCardText><form class="d-flex flex-wrap ga-4" @submit.prevent="load()"><VTextField v-model="q" :label="t('Cari toko, admin, atau email','Search store, owner, or email')" hide-details style="min-width:220px"/><VSelect v-model="status" :items="[{title:t('Aktif','Active'),value:'active'},{title:t('Ditangguhkan','Suspended'),value:'suspended'},{title:t('Diarsipkan','Archived'),value:'archived'},{title:t('Dihapus','Deleted'),value:'deleted'}]" :label="t('Status','Status')" hide-details style="max-width:240px"/><VBtn type="submit">{{t('Cari','Search')}}</VBtn></form></VCardText>
<VProgressLinear v-if="busy" indeterminate/>
<VTable><thead><tr><th>No.</th><th>{{t('Toko','Store')}}</th><th>{{t('Admin pemilik','Owner administrator')}}</th><th>{{t('Anggota','Members')}}</th><th>{{t('Status','Status')}}</th><th>{{t('Aksi','Actions')}}</th></tr></thead><tbody><tr v-for="(row,i) in result.data" :key="row.id"><td>{{(page-1)*size+Number(i)+1}}</td><td><strong>{{row.name}}</strong><div class="text-caption">{{row.timezone}}</div></td><td>{{row.owner}}<div class="text-caption">{{row.email}}</div></td><td>{{row.members}}</td><td><VChip size="small" :color="row.deleted_at?'error':row.suspended_at?'warning':'success'">{{row.deleted_at?t('Dihapus','Deleted'):row.suspended_at?t('Ditangguhkan','Suspended'):row.archived_at?t('Diarsipkan','Archived'):t('Aktif','Active')}}</VChip></td><td><div class="d-inline-flex ga-1 py-2"><ActionIcon icon="ri-store-2-line" :label="t('Profil','Profile')" @click="profile=row.tenant_id"/><template v-if="!row.deleted_at"><ActionIcon :icon="row.suspended_at?'ri-play-circle-line':'ri-pause-circle-line'" :color="row.suspended_at?'success':'warning'" :label="row.suspended_at?t('Aktifkan','Resume'):t('Tangguhkan','Suspend')" @click="choose(row,row.suspended_at?'resume':'suspend')"/><ActionIcon icon="ri-archive-line" color="secondary" :label="t('Arsipkan','Archive')" @click="choose(row,'archive')"/><ActionIcon icon="ri-delete-bin-line" color="error" :label="t('Hapus','Delete')" @click="choose(row,'delete')"/></template></div></td></tr><tr v-if="!result.data?.length"><td colspan="6" class="text-center pa-10">{{t('Belum ada toko untuk filter ini.','No stores match these filters.')}}</td></tr></tbody></VTable>
<ListPagination class="px-5" :model-value="page" :length="result.last_page??1" :page-size="size" @update:model-value="load" @update:page-size="size=$event;load()"/>
</VCard><PlatformProfile v-model="profile"/>
<FormDialog modern :busy="busy" :model-value="!!target" :title="t('Konfirmasi perubahan akses','Confirm access change')" @update:model-value="target=null"><form class="d-flex flex-column ga-4" @submit.prevent="save"><strong>{{target?.name}} · {{target?.owner}}</strong><VAlert variant="tonal" type="info">{{t('Histori transaksi dan pembayaran tetap tersimpan. Penghapusan mencabut akses akun dan menonaktifkan toko.','Transaction and payment history is retained. Deletion revokes account access and disables the store.')}}</VAlert><VTextField v-model="reason" required maxlength="300" :label="t('Alasan','Reason')"/><VTextField v-model="password" required type="password" :label="t('Kata sandi Super Admin','Super Admin password')"/><VBtn type="submit" :loading="busy" :color="action==='delete'?'error':'primary'">{{t('Konfirmasi','Confirm')}}</VBtn></form></FormDialog>
</template>
