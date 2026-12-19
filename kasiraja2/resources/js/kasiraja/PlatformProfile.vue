<script setup lang="ts">
import ActionIcon from './materialize/ActionIcon.vue'
import {ref,watch,computed} from 'vue'
import {usePreferences} from './preferences'
import {platformRequest} from './platformApi'
import FormDialog from './materialize/FormDialog.vue'
import {saleMoney} from './salesApi'
const {t}=usePreferences()
const id=defineModel<number>()
const editing=ref<any>(),memberAction=ref('edit'),memberReason=ref(''),memberPassword=ref('');
async function updateMember(){busy.value=true;try{await platformRequest('users/'+editing.value.id,'PUT',{...editing.value,action:memberAction.value,reason:memberReason.value,password:memberPassword.value});editing.value=null;await load()}catch(e){error.value=(e as Error).message}finally{busy.value=false;memberPassword.value=''}}
const tab=ref(0),profile=ref<any>(),error=ref(''),busy=ref(false),password=ref(''),reason=ref(''),confirm=ref(false)
const tabs=computed(()=>[t('Ringkasan','Overview'),t('Langganan','Subscription'),t('Anggota','Members'),t('Pembayaran','Payments'),t('Aktivitas','Activity')])
const endpoint=computed(()=>'tenants/'+id.value)
let seq=0
async function load(page=1){
 const n=++seq;busy.value=true;error.value=''
 try{const res=await platformRequest(endpoint.value+'/profile?page='+page);if(n===seq)profile.value=res}
 catch(e){if(n===seq)error.value=(e as Error).message}finally{if(n===seq)busy.value=false}
}
watch(id,v=>{seq++;tab.value=0;profile.value=null;password.value='';reason.value='';confirm.value=false;if(v)load()})
async function save(){
 busy.value=true
 try{
 await platformRequest(endpoint.value+'/suspend','POST',{password:password.value,reason:reason.value,suspended:!profile.value.suspended})
 confirm.value=false;reason.value='';await load()
 }catch(e){error.value=(e as Error).message}finally{password.value='';busy.value=false}
}
function localDate(value?:string){if(!value)return '—';const d=new Date(value.replace(' ','T')+(/Z$|[+-]\d\d:\d\d$/.test(value)?'':'Z'));return Number.isNaN(d.getTime())?'—':new Intl.DateTimeFormat(t('id-ID','en-GB'),{dateStyle:'medium',timeStyle:'short',timeZone:profile.value?.stores?.[0]?.timezone??'Asia/Jakarta'}).format(d)}
function statusLabel(value?:string){return ({active:t('Aktif','Active'),trial:t('Uji coba','Trial'),expired:t('Berakhir','Expired'),suspended:t('Ditangguhkan','Suspended')})[value??'']??value??'—'}
</script>
<template>
<FormDialog modern :body-min-height="640" :model-value="!!id" :title="profile?.tenant.name??'Merchant'" :width="810" @update:model-value="id=undefined">
<VProgressLinear v-if="busy" indeterminate/>
<VAlert v-if="error" type="error">{{error}}</VAlert>
<template v-if="profile">
<div role="tablist" :aria-label="t('Detail toko','Store details')" class="profile-tabs mb-6"><VBtn v-for="(label,i) in tabs" :key="i" role="tab" :aria-selected="tab===i" :tabindex="tab===i?0:-1" :variant="tab===i?'tonal':'text'" :color="tab===i?'primary':'secondary'" @click="tab=i" @keydown.right.prevent="tab=(i+1)%tabs.length;$nextTick(()=>($event.target as HTMLElement)?.parentElement?.querySelectorAll('button')[tab]?.focus())" @keydown.left.prevent="tab=(i+tabs.length-1)%tabs.length;$nextTick(()=>($event.target as HTMLElement)?.parentElement?.querySelectorAll('button')[tab]?.focus())">{{label}}</VBtn></div>
<div v-if="tab===0" class="d-flex flex-column ga-4">
<VRow><VCol cols="12" sm="6"><VSheet border rounded="lg" class="pa-5 h-100"><VIcon icon="ri-user-star-line" color="primary" class="mb-3"/><p class="text-caption">{{t('Admin pemilik','Owner administrator')}}</p><h3 class="text-h6 mt-2">{{profile.tenant.owner}}</h3><p class="mt-1 text-body-2 text-break">{{profile.tenant.email}}</p></VSheet></VCol><VCol cols="12" sm="6"><VSheet border rounded="lg" class="pa-5 h-100"><VIcon icon="ri-store-2-line" color="primary" class="mb-3"/><p class="text-caption">{{t('Identitas toko','Store identity')}}</p><div v-for="store in profile.stores" :key="store.id"><h3 class="text-h6 mt-2">{{store.name}}</h3><p class="text-caption mt-1">{{store.timezone}}</p></div></VSheet></VCol></VRow>
<div class="d-flex flex-wrap align-center ga-3"><strong>{{profile.subscription?.name??t('Tanpa paket','No plan')}}</strong><VChip size="small" :color="profile.suspended?'warning':profile.subscription?.status==='active'?'success':'info'">{{profile.suspended?t('Ditangguhkan','Suspended'):statusLabel(profile.subscription?.status)}}</VChip><span class="text-body-2 text-medium-emphasis">{{t('Berlaku sampai','Valid until')}} {{localDate(profile.subscription?.ends_at)}}</span></div>
<VRow><VCol cols="12" sm="6"><div class="pa-4 rounded-lg bg-surface-variant"><p class="text-caption">{{t('Produk','Products')}}</p><strong>{{profile.products}} / {{profile.subscription?.product_limit??'—'}}</strong><VProgressLinear class="mt-3" :model-value="Math.min(100,100*profile.products/(profile.subscription?.product_limit||1))" rounded height="6"/></div></VCol><VCol cols="12" sm="6"><div class="pa-4 rounded-lg bg-surface-variant"><p class="text-caption">{{t('Pengguna termasuk admin','Users including owner')}}</p><strong>{{profile.members.total}} / {{profile.subscription?.user_limit??'—'}}</strong><VProgressLinear class="mt-3" :model-value="Math.min(100,100*profile.members.total/(profile.subscription?.user_limit||1))" rounded height="6"/></div></VCol></VRow><p class="text-body-2 text-medium-emphasis">{{t('Permintaan AI · 30 hari terakhir','AI requests · last 30 days')}}: {{profile.ai}}</p>
<VBtn variant="tonal" :color="profile.suspended?'success':'error'" @click="confirm=!confirm;password=''">{{profile.suspended?t('Aktifkan kembali','Resume operations'):t('Tangguhkan transaksi baru','Suspend new transactions')}}</VBtn>
<form v-if="confirm" class="d-flex flex-column ga-4" @submit.prevent="save">
<VAlert type="info" variant="tonal">{{t('Pesanan berjalan tetap bisa diselesaikan. Masa langganan tidak berubah.','Existing orders can still be completed. The subscription term stays unchanged.')}}</VAlert>
<VTextField v-model="reason" required maxlength="300" :label="t('Alasan','Reason')"/>
<VTextField v-model="password" required type="password" autocomplete="current-password" :label="t('Kata sandi','Password')"/>
<VBtn type="submit" :loading="busy">{{t('Konfirmasi','Confirm')}}</VBtn>
</form></div>
<div v-else-if="tab===1" class="d-flex flex-column ga-4"><h3 class="text-h6">{{profile.subscription?.name}}</h3><VChip size="small" color="info" class="align-self-start">{{statusLabel(profile.subscription?.status)}}</VChip><p>{{t('Berlaku sampai','Valid until')}} {{localDate(profile.subscription?.ends_at)}}</p><VBtn to="/platform/tenants" variant="tonal">{{t('Kelola langganan','Manage subscription')}}</VBtn></div>
<div v-else-if="tab===2"><VTable><thead><tr><th>{{t('Anggota','Member')}}</th><th>Email</th><th>{{t('Aksi','Actions')}}</th></tr></thead><tbody><tr v-for="u in profile.members.data" :key="u.id"><td>{{u.name}}</td><td>{{u.email}}</td><td><ActionIcon icon="ri-user-settings-line" :label="t('Kelola','Manage')" @click="editing={...u};memberReason='';memberPassword='';memberAction='edit'"/></td></tr></tbody></VTable><form v-if="editing" class="d-flex flex-column ga-4 my-6" @submit.prevent="updateMember"><VSelect v-model="memberAction" :items="[{title:t('Ubah','Edit'),value:'edit'},{title:t('Tangguhkan','Suspend'),value:'suspend'},{title:t('Aktifkan','Resume'),value:'resume'},{title:t('Hapus','Delete'),value:'delete'}]" :label="t('Tindakan','Action')"/><template v-if="memberAction==='edit'"><VTextField v-model="editing.name" :label="t('Nama','Name')" required/><VTextField v-model="editing.email" label="Email" type="email" required/><VSelect v-if="editing.id!==profile.tenant.owner_id" v-model="editing.role_id" :items="profile.roles" item-title="name" item-value="id" :label="t('Peran','Role')"/></template><VTextField v-model="memberReason" :label="t('Alasan','Reason')" required/><VTextField v-model="memberPassword" type="password" :label="t('Kata sandi Super Admin','Super Admin password')" required/><div class="d-flex ga-3"><VBtn type="submit" :loading="busy">{{t('Simpan','Save')}}</VBtn><VBtn variant="text" @click="editing=null">{{t('Batal','Cancel')}}</VBtn></div></form>
<VPagination v-if="profile.members.last_page>1" :length="profile.members.last_page" :model-value="profile.members.current_page" @update:model-value="load"/></div>
<div v-else><p v-for="(item,i) in (tab===3?profile.payments:profile.activity)" :key="i">{{localDate(item.created_at)}} · {{(item.kind??item.action??'').replaceAll('_',' ')}} {{item.amount_minor!=null?saleMoney(item.amount_minor):''}}</p>
<div v-if="!(tab===3?profile.payments:profile.activity).length" class="text-center py-12"><VIcon :icon="tab===3?'ri-bank-card-line':'ri-history-line'" size="42" color="secondary"/><p class="mt-4 text-medium-emphasis">{{t('Belum ada riwayat.','No history yet.')}}</p></div></div>
</template></FormDialog>
</template>

<style scoped>
.profile-tabs{display:flex;gap:8px;overflow-x:auto;max-width:100%;padding:4px 0 8px}.profile-tabs .v-btn{flex:0 0 auto;min-height:44px}
</style>
