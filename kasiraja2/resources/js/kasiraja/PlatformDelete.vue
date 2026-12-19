<script setup lang="ts">
import {ref} from 'vue'
import FormDialog from './materialize/FormDialog.vue'
import {platformRequest} from './platformApi'
import {usePreferences} from './preferences'
const props=defineProps<{resource:string}>(),id=defineModel<number>(),emit=defineEmits<{done:[]}>()
const {t}=usePreferences(),reason=ref(''),password=ref(''),busy=ref(false),error=ref('')
async function save(){busy.value=true;error.value='';try{await platformRequest('records/'+props.resource+'/'+id.value,'DELETE',{reason:reason.value,password:password.value});id.value=undefined;reason.value='';emit('done')}catch(e){error.value=(e as Error).message}finally{busy.value=false;password.value=''}}
</script>
<template><FormDialog :model-value="!!id" :title="t('Hapus data','Delete record')" :busy="busy" @update:model-value="id=undefined"><form class="d-flex flex-column ga-4" @submit.prevent="save"><VAlert v-if="error" type="error">{{error}}</VAlert><p>{{t('Data dihapus dari daftar aktif. Riwayat yang sudah tercatat tetap tersimpan.','The record is removed from active lists. Existing history is retained.')}}</p><VTextField v-model="reason" :label="t('Alasan','Reason')" maxlength="300" required/><VTextField v-model="password" type="password" :label="t('Kata sandi Super Admin','Super Admin password')" required/><div class="d-flex ga-3"><VBtn type="submit" color="error" :loading="busy">{{t('Hapus','Delete')}}</VBtn><VBtn variant="text" @click="id=undefined">{{t('Batal','Cancel')}}</VBtn></div></form></FormDialog></template>
