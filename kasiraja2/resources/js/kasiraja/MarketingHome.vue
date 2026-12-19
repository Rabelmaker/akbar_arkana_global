<script setup lang="ts">
import {ref,onMounted} from 'vue'
import {apiFetch} from './http'
import Brand from './Brand.vue'
import ReferralCard from './ReferralCard.vue'
import {usePreferences} from './preferences'
const {t}=usePreferences(),busy=ref(false),error=ref('')
async function demo(){busy.value=true;try{const r=await apiFetch('/api/v1/platform/sandbox',{method:'POST'});if(!r.ok)throw Error(t('Demo belum dapat dibuka.','Demo unavailable.'));const e=await apiFetch('/api/v1/platform/sandbox/enter',{method:'POST'});if(!e.ok)throw Error('Demo unavailable');location.assign('/dashboard')}catch(e){error.value=(e as Error).message}finally{busy.value=false}}
onMounted(async()=>{const r=await apiFetch('/api/v1/session');if(r.ok){const u=await r.json();if(u.account_type!=='marketing')location.assign('/onboarding')}})
</script>
<template><main class="pa-6 mx-auto" style="max-width:1080px"><header class="d-flex justify-space-between align-center mb-8"><Brand to="/marketing"/><VBtn to="/settings/profile" variant="text">{{t('Profil saya','My profile')}}</VBtn></header><h1 class="text-h4 mb-3">{{t('Partner marketing rejify','rejify marketing partner')}}</h1><p class="text-medium-emphasis mb-6">{{t('Bagikan referral dan tunjukkan pengalaman mengelola toko melalui demo.','Share your referral and demonstrate the store management experience.')}}</p><VAlert v-if="error" type="error">{{error}}</VAlert><VCard><VCardText class="pa-6"><VIcon icon="ri-flask-line" size="36" color="primary" class="mb-4"/><h2 class="text-h5 mb-3">{{t('Toko demo siap digunakan','Your demo store is ready')}}</h2><p class="mb-5">{{t('Coba katalog, kasir, resep, pesanan dan laporan dengan data contoh. Pembayaran dan AI memakai simulasi.','Explore catalog, checkout, recipes, orders and reports with sample data. Payments and AI are simulated.')}}</p><VBtn :loading="busy" @click="demo">{{t('Masuk demo','Enter demo')}}</VBtn></VCardText></VCard><ReferralCard/></main></template>
