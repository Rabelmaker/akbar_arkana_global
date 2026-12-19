<script setup lang="ts">
import ListPagination from './ListPagination.vue'
import {computed,ref,watch} from 'vue'
import {usePreferences} from './preferences'
import {platformRequest} from './platformApi'
import {saleMoney} from './salesApi'
import FormDialog from './materialize/FormDialog.vue'
const {t}=usePreferences()
const props=defineProps<{section:string}>()
const titles=computed<Record<string,string>>(()=>({
 health:t('Kesehatan sistem','System health'),accounts:t('Akun pengguna','User accounts'),
 sessions:t('Sesi aktif','Active sessions'),reconciliation:t('Rekonsiliasi pembayaran','Payment reconciliation')
}))
const result=ref<any>({}),error=ref(''),busy=ref(false),page=ref(1),pageSize=ref(10),q=ref(''),conflicts=ref(false)
const selected=ref<any>(),opened=ref(false),reason=ref(''),password=ref(''),branch=ref<number>(),saving=ref(false),problem=ref('')
const unknown=computed(()=>t('Belum terverifikasi','Not verified'))
function download(){
 const records=result.value.data.map((r:any)=>[r.id,r.name,r.amount_minor,r.paid_at,issues.value[r.issue]])
 const csv=[['ID','Merchant','Amount (minor)','UTC','Status'],...records].map(row=>row.map((v:unknown)=>{
 const text=String(v??'')
 return '"'+(/^[\s]*[=+@-]/.test(text)?"'":"")+text.replaceAll('"','""')+'"'
 }).join(',')).join('\r\n')
 const link=document.createElement('a')
 link.href=URL.createObjectURL(new Blob(['\uFEFF',csv],{type:'text/csv;charset=utf-8'}))
 link.download='rejify-reconciliation-'+page.value+'.csv';link.click()
 setTimeout(()=>URL.revokeObjectURL(link.href),1000)
}
const health=computed(()=>{
 const v=result.value
 return [
 ['Database',v.database_ms!=null?v.database_ms+' ms':null],
 ['Scheduler',v.beats?.scheduler && new Date(v.beats.scheduler).toLocaleString()],
 ['Worker · '+v.queue,v.queue!=='sync' && v.beats?.worker ? new Date(v.beats.worker).toLocaleString():null],
 [t('Antrean','Queued jobs'),v.waiting],[t('Pekerjaan gagal','Failed jobs'),v.failed],
 [t('Ruang kosong','Free space'),v.free_gb!=null?v.free_gb+' GB':null],
 [t('Akses tulis','Write access'),v.writable?t('Tersedia','Available'):t('Tidak tersedia','Unavailable')],
 ['Email · '+v.mail,['log','array'].includes(v.mail)?t('Simulasi lokal','Local simulation'):null],
 ['Realtime · '+v.broadcast,null],['Backup',null],
 [t('2FA Super Admin','Super Admin 2FA'),v.mfa_required==null?null:v.mfa_required?t('Wajib','Required'):t('Opsional','Optional')],
 [t('Ekstensi GeoIP','GeoIP extension'),v.geoip_extension==null?null:v.geoip_extension?t('Terpasang','Installed'):t('Belum terpasang','Not installed')],
 [t('Paket dengan kuota beberapa toko','Multi-store plans'),v.legacy_plans],
 ['Gateway · '+v.mode,v.gateway?t('Terkonfigurasi','Configured'):t('Belum dikonfigurasi','Not configured')],
 [t('AI gagal · 24 jam','AI errors · 24h'),v.ai_errors]
 ]
})
const issues=computed<Record<string,string>>(()=>({review:t('Perlu ditinjau','Review required'),missing:t('Aktivasi tidak ditemukan','Activation missing'),duplicate:t('Aktivasi ganda','Duplicate activation'),mismatch:t('Data berbeda','Mismatch'),matched:t('Cocok','Matched')}))
async function load(n=1){
 busy.value=true;error.value='';page.value=n
 try{result.value=await platformRequest(props.section+'?'+new URLSearchParams({page:String(n),per_page:String(pageSize.value),q:q.value,conflicts:conflicts.value?'1':'0'}))}
 catch(e){error.value=(e as Error).message}
 finally{busy.value=false}
}
watch(()=>props.section,()=>load(),{immediate:true})
function open(row:any){
 selected.value=row;branch.value=row.assigned_merchant_id;reason.value='';problem.value='';opened.value=true
}
watch(opened,v=>{if(!v)password.value=''})
async function submit(){
 saving.value=true;problem.value=''
 try{
 const assignment=props.section==='accounts'
 await platformRequest(assignment?'accounts/assign':'sessions/revoke','POST',{user_id:selected.value.id,reason:reason.value,password:password.value,...(assignment?{previous:selected.value.assigned_merchant_id,merchant_id:branch.value}:{})})
 opened.value=false;await load(page.value)
 }catch(e){problem.value=(e as Error).message}finally{saving.value=false;password.value=''}
}
</script>
<template>
<section>
<header class="page-heading">
<div><RouterLink to="/platform/overview" class="text-primary text-body-2">rejify / {{t('Ringkasan','Overview')}}</RouterLink>
<h1 class="text-h4 mt-2">{{titles[section]}}</h1></div>
<VBtn v-if="section==='reconciliation'&&result.data?.length&&!busy&&!error" variant="text" prepend-icon="ri-download-line" @click="download">{{t('Ekspor halaman ini','Export current page')}} · CSV</VBtn>

</header>
<VAlert v-if="error" type="error" variant="tonal">{{error}}</VAlert>
<VProgressLinear v-else-if="busy" indeterminate/>
<VRow v-else-if="section==='health'">
<VCol v-for="[label,value] in health" :key="label" cols="12" sm="6" lg="4">
<VCard class="h-100"><VCardText><div class="text-medium-emphasis mb-2">{{label}}</div><strong class="text-h6">{{value??unknown}}</strong></VCardText></VCard>
</VCol></VRow>
<VCard v-else>
<form v-if="section==='accounts'" class="d-flex flex-wrap align-center ga-4 pa-5" @submit.prevent="load()">
<VTextField v-model="q" :label="t('Nama atau email','Name or email')" hide-details style="min-width:180px" clearable @click:clear="q=''"/>
<VCheckbox v-model="conflicts" :label="t('Lebih dari satu toko','Multiple stores')" hide-details/>
<VBtn type="submit">{{t('Cari','Search')}}</VBtn></form>
<VAlert v-if="result.available===false" variant="tonal" type="info">{{t('Daftar sesi memerlukan penyimpanan sesi database.','Session listing requires database sessions.')}}</VAlert>
<div v-else-if="!result.data?.length" class="text-center pa-8">{{t('Tidak ada data yang sesuai.','No matching records.')}}</div>
<div v-for="row in result.data" :key="row.id" class="entry">
<div><strong>{{row.name}}</strong><div class="text-body-2 text-medium-emphasis">{{row.email??row.id}}</div></div>
<template v-if="section==='accounts'">
<div class="d-flex flex-wrap ga-2"><VChip v-for="shop in row.shops" :key="shop.id" :color="row.assigned_merchant_id===shop.id?'primary':'secondary'">{{shop.name}}{{shop.id===row.assigned_merchant_id?' ✓':''}}</VChip></div>
<VBtn v-if="row.shops.length>1 || !row.assigned_merchant_id" variant="tonal" @click="open(row)">{{t('Tinjau akses','Review access')}}</VBtn>
</template>
<template v-else-if="section==='sessions'">
<span>{{row.total}} {{t('sesi','sessions')}} · {{new Date(row.last_seen*1000).toLocaleString()}}</span>
<VBtn v-if="row.can_revoke" variant="tonal" color="error" @click="open(row)">{{t('Cabut semua sesi','Revoke all sessions')}}</VBtn>
</template>
<template v-else><span>{{saleMoney(row.amount_minor)}} · {{row.paid_at}}</span>
<VChip :color="row.issue==='matched'?'success':'warning'">{{issues[row.issue]}}</VChip></template>
</div>
<ListPagination class="px-5" :model-value="page" :length="result.last_page??1" :page-size="pageSize" :disabled="busy" @update:model-value="load" @update:page-size="pageSize=$event;load()"/>
</VCard>
<FormDialog v-model="opened" :title="titles[section]" :busy="saving">
<form class="d-flex flex-column ga-4" @submit.prevent="submit">
<strong>{{selected?.name}} · {{selected?.email}}</strong>
<template v-if="section==='accounts'">
<VSelect v-model="branch" :items="selected?.shops" item-title="name" item-value="id" :label="t('Toko utama','Primary store')" hide-details/>
<VAlert type="info" variant="tonal">{{t('Akses hanya berlaku di toko pilihan. Toko lain harus memiliki admin pengganti.','Only the chosen store stays accessible. Other stores need replacement admins.')}}</VAlert>
<p v-if="branch">{{t('Akses ditinggalkan','Access removed')}} · {{selected?.shops.filter((s:any)=>s.id!==branch).map((s:any)=>s.name).join(', ')||'—'}}</p>
</template>
<VAlert v-else type="warning" variant="tonal">{{t('Pengguna akan keluar dari semua perangkat.','The user will be signed out on all devices.')}}</VAlert>
<VTextField v-model="reason" required maxlength="300" :label="t('Alasan','Reason')" hide-details/>
<VTextField v-model="password" required type="password" autocomplete="current-password" :label="t('Kata sandi Anda','Your password')" hide-details/>
<VAlert v-if="problem" type="error">{{problem}}</VAlert>
<VBtn type="submit" :loading="saving" :disabled="section==='accounts'&&(!branch||branch===selected?.assigned_merchant_id)">{{t('Konfirmasi','Confirm')}}</VBtn>
</form></FormDialog>
</section>
</template>
<style scoped>
.entry{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr) auto;gap:16px;padding:18px 24px;align-items:center;overflow-wrap:anywhere;border-top:1px solid rgba(var(--v-theme-on-surface),.1)}
@media(max-width:800px){.entry{grid-template-columns:1fr;justify-items:start;padding:16px}}
</style>
