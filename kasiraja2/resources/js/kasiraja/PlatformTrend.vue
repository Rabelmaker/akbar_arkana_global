<script setup lang="ts">
import {ref,computed,onMounted} from 'vue'
import {platformRequest} from './platformApi'
import {usePreferences} from './preferences'
import {saleMoney} from './salesApi'
const {t}=usePreferences()
const date=(d:Date)=>new Intl.DateTimeFormat('sv-SE',{timeZone:'Asia/Jakarta'}).format(d)
const from=ref(''),to=ref(''),days=ref(30),busy=ref(false),error=ref('')
type Point={day:string,revenue:number,new:number}
const data=ref<{converted:number,series:Point[],mrr:number,unknown:number,expiring:{name:string,ends_at:string}[]}>()
const field=ref<'revenue'|'new'>('revenue')
const peak=computed(()=>Math.max(1,...(data.value?.series??[]).map(p=>p[field.value])))
function preset(n:number){
 days.value=n;to.value=date(new Date());from.value=date(new Date(Date.now()-(n-1)*86400000));load()
}
async function load(){
 busy.value=true;error.value=''
 try{data.value=await platformRequest('analytics?from='+from.value+'&to='+to.value)}
 catch(e){error.value=(e as Error).message}finally{busy.value=false}
}
const format=(v:number)=>field.value==='revenue'?saleMoney(v):v
onMounted(()=>preset(30))
</script>
<template>
<VRow class="mt-4">
<VCol cols="12" md="8"><VCard class="h-100"><VCardText>
<div class="d-flex flex-wrap ga-3 align-center mb-5">
<VBtn v-for="n in [7,30,90]" :key="n" size="small" :disabled="busy" :variant="days===n?'flat':'tonal'" @click="preset(n)">{{n}} {{t('hari','days')}}</VBtn>
<VSpacer/><VBtn size="small" variant="text" @click="field=field==='new'?'revenue':'new'">{{field==='new'?t('Lihat pendapatan','View revenue'):t('Lihat merchant baru','View new merchants')}}</VBtn>
</div>
<form class="d-flex flex-wrap ga-3 align-center mb-5" @submit.prevent="days=0;load()">
<VTextField v-model="from" type="date" :label="t('Dari','From')" hide-details required/>
<VTextField v-model="to" type="date" :label="t('Sampai','Until')" :min="from" hide-details required/>
<VBtn type="submit" :loading="busy" variant="tonal">{{t('Tampilkan','Apply')}}</VBtn></form>
<VAlert v-if="error" type="error">{{error}}</VAlert>
<template v-else-if="data&&!busy">
<div>{{field==='new'?t('Merchant baru','New merchants'):t('Pendapatan terverifikasi','Verified revenue')}}</div>
<strong class="text-h5">{{format(data.series.reduce((a,p)=>a+p[field],0))}}</strong>
<div v-if="!data.series.some(p=>p[field])" class="d-flex align-center justify-center text-medium-emphasis text-center py-10">{{t('Belum ada data pada periode ini.','No data in this period.')}}</div><div v-else class="bars"><div v-for="p in data.series" :key="p.day" tabindex="0" :style="{height:Math.max(1,p[field]/peak*100)+'%'}"><VTooltip activator="parent" :text="p.day+' · '+format(p[field])"/></div></div>
<div class="d-flex justify-space-between text-caption"><span>{{data.series[0]?.day}}</span>{{data.series.at(-1)?.day}}</div>
</template></VCardText></VCard></VCol>
<VCol cols="12" md="4"><VCard class="h-100"><VCardText v-if="data">
<div>{{t('Pendapatan berulang bulanan','Monthly recurring revenue')}} · MRR</div>
<strong class="text-h5">{{saleMoney(data.mrr)}}</strong>
<p v-if="data.unknown" class="text-caption">{{data.unknown}} {{t('langganan tanpa data lengkap dikecualikan','incomplete subscriptions excluded')}}</p>
<p class="mt-4">{{t('Trial menjadi berbayar','Trial conversions')}} · {{data.converted??0}}</p><VDivider class="my-5"/><strong>{{t('Berakhir dalam 7 hari','Expiring in 7 days')}}</strong>
<p v-if="!data.expiring.length" class="mt-4">{{t('Tidak ada langganan yang segera berakhir.','No subscriptions expiring soon.')}}</p>
<div v-for="s in data.expiring.slice(0,5)" :key="s.name+s.ends_at" class="d-flex flex-wrap justify-space-between ga-2 mt-3"><span>{{s.name}}</span><small>{{s.ends_at.slice(0,10)}}</small></div>
<VBtn class="mt-5" variant="tonal" to="/platform/tenants?status=expiring">{{t('Lihat semua langganan','View all subscriptions')}}</VBtn>
</VCardText></VCard></VCol></VRow>
</template>
<style scoped>
.bars{display:flex;align-items:end;justify-content:space-evenly;height:148px;gap:2px;margin:16px 0 6px;overflow-x:auto}
.bars>div{flex:1;min-width:2px;max-width:44px;background:rgb(var(--v-theme-primary));border-radius:4px 4px 0 0}
.bars>div:is(:hover,:focus){background:#65d52e}
</style>
