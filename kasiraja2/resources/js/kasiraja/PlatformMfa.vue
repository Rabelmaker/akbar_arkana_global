<script setup lang="ts">
import {useRoute,useRouter} from 'vue-router'
const route=useRoute(),router=useRouter()
import {ref,onMounted} from 'vue'
import {apiFetch} from './http'
import {platformRequest} from './platformApi'
import {usePreferences} from './preferences'
const {t}=usePreferences()
const enabled=ref(true),required=ref(false),password=ref(''),code=ref(''),key=ref(''),codes=ref<string[]>([]),error=ref(''),busy=ref(false),editing=ref(false)
onMounted(async()=>{
 try{
 const s=await platformRequest('session')
 enabled.value=s.two_factor!==false
 required.value=!!s.required
 editing.value=required.value&&!enabled.value
 }catch(e){error.value=(e as Error).message}
})
async function request(path:string,body?:object){
 const response=await apiFetch('/user/'+path,{method:body?'POST':'GET',headers:{Accept:'application/json','Content-Type':'application/json'},body:body?JSON.stringify(body):undefined})
 const json=await response.json().catch(()=>null)
 if(!response.ok)throw new Error(json?.message??t('Verifikasi gagal','Verification failed'))
 return json
}
async function submit(){
 busy.value=true;error.value=''
 try{
 if(!key.value){
 await request('confirm-password',{password:password.value})
 await request('two-factor-authentication',{})
 key.value=(await request('two-factor-secret-key')).secretKey
 }else{
 await request('confirmed-two-factor-authentication',{code:code.value})
 key.value='';code.value=''
 codes.value=await request('two-factor-recovery-codes')
 }
 }catch(e){error.value=(e as Error).message}finally{password.value='';busy.value=false}
}
</script>
<template>
<VAlert v-if="error" type="error" class="mb-4">{{error}}</VAlert>
<VCard v-if="!enabled&&(required||route.path==='/platform/security')" class="mb-6">
<VCardText>
<h2 class="text-h6 mb-3">{{t('Autentikasi dua faktor','Two-factor authentication')}}</h2>
<VBtn v-if="!editing" @click="editing=true">{{t('Aktifkan','Enable')}}</VBtn>
<template v-else-if="codes.length">
<p>{{t('Simpan kode pemulihan sekali pakai di tempat aman.','Store these single-use recovery codes securely.')}}</p>
<pre class="my-4">{{codes.join('\n')}}</pre>
<VBtn @click="router.go(0)">{{t('Kode sudah disimpan','Codes saved')}}</VBtn>
</template>
<form v-else class="d-flex flex-column ga-4" @submit.prevent="submit">
<template v-if="key">
<p>{{t('Masukkan kunci ini di aplikasi autentikator, lalu ketik kode enam digit.','Enter this key in your authenticator and type the six-digit code.')}}</p>
<code style="overflow-wrap:anywhere">{{key}}</code>
<VTextField v-model="code" autocomplete="one-time-code" inputmode="numeric" required :label="t('Kode verifikasi','Verification code')"/>
</template>
<VTextField v-else v-model="password" type="password" autocomplete="current-password" required :label="t('Konfirmasi kata sandi','Confirm password')"/>
<VBtn type="submit" :loading="busy">{{t('Lanjutkan','Continue')}}</VBtn>
</form></VCardText></VCard>
</template>
