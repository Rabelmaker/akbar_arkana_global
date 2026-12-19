<script setup lang="ts">
import {ref,onMounted} from 'vue'
import {saleMoney} from './salesApi'
import {apiFetch} from './http'
import {usePreferences} from './preferences'
const {t}=usePreferences(),data=ref<any>(),error=ref(''),copied=ref(false)
async function copy(){try{await navigator.clipboard.writeText(data.value.url);copied.value=true}catch{error.value=t('Salin tautan secara manual.','Copy the link manually.')}}
onMounted(async()=>{try{const r=await apiFetch('/api/v1/referral');if(!r.ok)throw Error(t('Referral belum dapat dimuat.','Referral unavailable.'));data.value=await r.json()}catch(e){error.value=(e as Error).message}})
</script>
<template><VCard class="mt-6" variant="outlined"><VCardItem :title="t('Referral Anda','Your referral')"/><VCardText class="d-flex flex-column ga-4"><VAlert v-if="error" type="warning" variant="tonal">{{error}}</VAlert><template v-if="data"><strong class="text-h5">{{data.code}}</strong><VTextField :model-value="data.url" readonly :label="t('Tautan pendaftaran','Registration link')" hide-details/><div class="d-flex flex-wrap ga-3 align-center"><VBtn variant="tonal" prepend-icon="ri-file-copy-line" @click="copy">{{copied?t('Tersalin','Copied'):t('Salin tautan','Copy link')}}</VBtn><span>{{data.referred}} {{t('pendaftaran toko','store registrations')}}</span></div><div v-if="data.commissions?.length" class="d-flex flex-wrap ga-4"><div v-for="commission in data.commissions" :key="commission.status"><span class="text-caption">{{commission.status}}</span><p class="font-weight-medium">{{saleMoney(Number(commission.amount_minor))}}</p></div></div><span class="text-caption">{{t('Komisi mengikuti program referral dan pembayaran yang memenuhi syarat.','Commissions follow the referral program and qualifying payments.')}}</span></template></VCardText></VCard></template>
