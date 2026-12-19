<script setup lang="ts">
import {ref,watch} from 'vue'
import {platformRequest} from './platformApi'
import {confirmAction} from './alerts'
import {usePreferences} from './preferences'
import FormDialog from './materialize/FormDialog.vue'
const {t}=usePreferences()
const tab=ref('incidents'),page=ref(1),result=ref<any>({}),selected=ref<any>(),detail=ref<any>(),busy=ref(false),error=ref(''),note=ref(''),minutes=ref(60),open=ref(false)
const labels:Record<string,string[]>={login_failed:['Login gagal','Failed sign-in'],login_success:['Login berhasil','Signed in'],multiple_accounts:['Percobaan banyak akun','Multiple accounts'],login_after_failures:['Login setelah kegagalan berulang','Login after repeated failures'],rate_limited:['Batas permintaan tercapai','Request limit reached'],access_denied:['Akses ditolak','Access denied'],open:['Perlu ditinjau','Needs review'],reviewed:['Ditinjau','Reviewed'],false_positive:['Salah deteksi','False positive'],warning:['Peringatan','Warning'],high:['Tinggi','High'],info:['Info','Info']}
const label=(key:string)=>labels[key]?t(labels[key][0],labels[key][1]):key
const filters=ref({risk:'',state:'',date:'',ip:'',email:''})
let revision=0
async function load(){
 const id=++revision
 error.value=''
 try{const res=await platformRequest('security/search?tab='+tab.value+'&page='+page.value,'POST',filters.value);if(id===revision)result.value=res}
 catch(e){error.value=(e as Error).message}
}
watch(tab,()=>{page.value=1;result.value={}})
watch([tab,page],load,{immediate:true})
async function inspect(row:any){
 busy.value=true;error.value=''
 try{detail.value=await platformRequest('security/'+row.id);selected.value=row;note.value='';open.value=true}
 catch(e){error.value=(e as Error).message}finally{busy.value=false}
}
async function act(action:string,title:string){
 if(!note.value.trim()||busy.value||!await confirmAction(title,note.value))return
 busy.value=true;error.value=''
 try{await platformRequest('security/'+selected.value.id,'POST',{action,note:note.value,minutes:minutes.value});open.value=false;await load()}
 catch(e){error.value=(e as Error).message}finally{busy.value=false}
}
</script>
<template>
<header class="page-heading"><h1 class="text-h4">{{t('Pusat keamanan','Security center')}}</h1></header>
<VAlert v-if="error&&!open" type="error">{{error}}</VAlert>
<VCard>
<form class="security-filters" @submit.prevent="page=1;load()">
<VSelect v-model="filters.risk" :items="[{title:t('Semua','All'),value:''},{title:t('Tinggi','High'),value:'high'},{title:t('Peringatan','Warning'),value:'warning'},{title:'Info',value:'info'}]" :label="t('Risiko','Risk')" hide-details/>
<VSelect v-model="filters.state" :items="[{title:t('Semua','All'),value:''},{title:t('Baru','Open'),value:'open'},{title:t('Ditinjau','Reviewed'),value:'reviewed'},{title:t('Alarm palsu','False positive'),value:'false_positive'}]" label="Status" hide-details/>
<VTextField v-model="filters.date" type="date" :label="t('Tanggal WIB','Date WIB')" hide-details/>
<VTextField v-model="filters.ip" label="IP" hide-details/>
<VTextField v-model="filters.email" type="email" label="Email" hide-details/>
<VBtn type="submit">{{t('Terapkan','Apply')}}</VBtn>
</form><VTabs v-model="tab"><VTab value="incidents">{{t('Anomali','Incidents')}}</VTab><VTab value="login">{{t('Riwayat login','Login history')}}</VTab><VTab value="blocks">{{t('IP diblokir','Blocked IPs')}}</VTab></VTabs>
<VCardText><p v-if="result.total===0" class="text-center py-10">{{t('Belum ada kejadian di sini.','No events here yet.')}}</p>
<VTable v-if="result.data?.length"><thead><tr><th>{{t('Kejadian','Event')}}</th><th>{{t('Perangkat','Device')}}</th><th>Status</th><th>{{t('Risiko','Risk')}}</th><th>{{t('Aksi','Actions')}}</th></tr></thead><tbody><tr v-for="row in result.data" :key="row.id"><td>
<span>{{row.id}} · <strong>{{label(row.kind)}}</strong><small class="d-block">{{new Date(row.created_at.replace(' ','T')+'Z').toLocaleString()}}</small></span>
</td><td>{{row.device}}</td><td>{{label(row.state)}} {{row.hits?'× '+row.hits:''}}</td><td>
<VChip :color="row.risk==='high'?'error':row.risk==='warning'?'warning':'info'">{{label(row.risk)}}</VChip></td><td><VBtn size="small" variant="tonal" :disabled="busy" @click="inspect(row)">{{t('Rincian','Details')}}</VBtn></td></tr></tbody></VTable>
<VPagination v-if="result.last_page>1" v-model="page" :length="result.last_page"/></VCardText></VCard>
<FormDialog v-model="open" :title="label(selected?.kind)||''" :busy="busy">
<div v-if="detail" class="d-flex flex-column ga-4">
<strong>{{detail.ip}} · {{selected.device}}</strong>
<span>{{detail.route}} · HTTP {{selected.status}} · {{t('Akun','Account')}} #{{detail.user_id??'—'}}</span>
<span v-if="detail.geo">{{detail.geo.city}} · {{detail.geo.country}} ({{t('Perkiraan IP','IP estimate')}}) {{detail.geo.lat}}, {{detail.geo.lng}}</span>
<span v-if="detail.location">GPS {{detail.location.lat}}, {{detail.location.lng}} ± {{detail.location.accuracy}} m</span>
<a v-for="point in [detail.location??detail.geo].filter(p=>p?.lat!=null && p?.lng!=null)" :key="point.lat" :href="'https://www.openstreetmap.org/#map=12/'+Number(point.lat).toFixed(2)+'/'+Number(point.lng).toFixed(2)" target="_blank" rel="noopener noreferrer" class="text-primary">
{{t('Buka area perkiraan di OpenStreetMap','Open approximate area in OpenStreetMap')}} ↗
</a>
<span v-if="!detail.geo&&!detail.location">{{t('Lokasi tidak tersedia','Location unavailable')}}</span>
<p v-if="detail.note">{{detail.note}}</p>
<VAlert v-if="error" type="error">{{error}}</VAlert>
<VTextField v-model="note" :label="t('Alasan tindakan','Reason for action')" maxlength="300"/>
<VSelect v-if="!detail.blocked" v-model="minutes" :items="[15,60,1440]" :label="t('Durasi blokir login (menit)','Login block duration (minutes)')"/>
<VDivider class="my-2"/><h3 class="text-subtitle-1">{{t('Tindakan keamanan','Security actions')}}</h3><div class="d-flex flex-wrap ga-3">
<VBtn v-for="action in selected.state?['reviewed','false_positive']:[]" :key="action" :disabled="!note.trim()" variant="tonal" @click="act(action,label(action))">{{label(action)}}</VBtn>
<VBtn v-if="detail.user_id" :disabled="!note.trim()" color="warning" @click="act('revoke',t('Cabut sesi','Revoke sessions'))">{{t('Cabut sesi','Revoke sessions')}}</VBtn>
<VBtn :disabled="!note.trim()" color="error" @click="act(detail.blocked?'unblock':'block',detail.blocked?t('Buka blokir','Unblock'):t('Blokir login','Block login'))">{{detail.blocked?t('Buka blokir','Unblock'):t('Blokir login','Block login')}}</VBtn>
</div></div></FormDialog>
</template>
<style scoped>.security-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(160px,100%),1fr));align-items:center;padding:20px;gap:16px}.event{display:grid;grid-template-columns:2fr 2fr 1fr auto;text-align:left;width:100%;align-items:center;gap:16px;padding:16px 8px;border-bottom:1px solid rgba(var(--v-theme-on-surface),.12);overflow-wrap:anywhere}.event:hover{background:rgba(var(--v-theme-primary),.06)}@media(max-width:760px){.event{grid-template-columns:1fr 1fr}}</style>
