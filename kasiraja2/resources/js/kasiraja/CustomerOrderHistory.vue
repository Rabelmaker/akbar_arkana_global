<script setup lang="ts">
import { removeGuestOrder } from './guestOrderStorage';
import { ref } from 'vue';
import { customerApi,type SelfOrder } from './customerApi';
import { saleMoney,saleStatus,saleStatusColor } from './salesApi';
import FormDialog from './materialize/FormDialog.vue';
const props=defineProps<{merchant:number;token:string}>();
const open=ref(false),loading=ref(false),error=ref(''),rows=ref<(SelfOrder&{tracking_url:string})[]>([]);
const signedIn=ref(false);
const orderPath=(url:string)=>new URL(url).pathname;
async function show(){open.value=true;loading.value=true;error.value='';try{const keys=['kasiraja.orders.merchant.'+props.merchant,'kasiraja.guest-orders.'+props.token];const urls:string[]=[];for(const key of keys){try{const list=JSON.parse(localStorage.getItem(key)??'[]');if(Array.isArray(list))urls.push(...list.filter((u:unknown)=>typeof u==='string'&&u.startsWith(location.origin+'/self-order/')&&/^[a-f0-9]{64}$/.test(u.split('/').pop()??'')));}catch{}}
const previous=localStorage.getItem('kasiraja.customer-order.'+props.token);if(previous?.startsWith(location.origin+'/self-order/')&&/^[a-f0-9]{64}$/.test(previous.split('/').pop()??''))urls.push(previous);
const results=await Promise.allSettled([...new Set(urls)].slice(0,30).map(async url=>({...await customerApi('/api/v1/self-order/'+url.split('/').pop()),tracking_url:url})));
const completed=results.flatMap(r=>r.status==='fulfilled'&&['completed','cancelled'].includes(r.value.status)?[r.value.tracking_url]:[]);for(const url of completed)removeGuestOrder(url);
let combined=results.flatMap(r=>r.status==='fulfilled'?[r.value]:[]).filter(o=>o.merchant_id===props.merchant&&!['completed','cancelled'].includes(o.status));
const unique=new Map<number,any>();for(const row of combined)unique.set(row.id,row);
rows.value=[...unique.values()].sort((a,b)=>Number(['completed','cancelled'].includes(a.status))-Number(['completed','cancelled'].includes(b.status))||b.id-a.id);
}catch(e){error.value=(e as Error).message;}finally{loading.value=false;}}
</script><template><VBtn class="customer-history-trigger" variant="tonal" size="small" prepend-icon="ri-history-line" @click="show">{{$ui("Riwayat pesanan")}}</VBtn><FormDialog v-model="open" :title="$ui('Riwayat pesanan')" :width="760"><p v-if="!signedIn" class="text-body-2 text-medium-emphasis mb-6">{{$ui("Pesanan tamu tersimpan pada perangkat ini.")}}</p><VProgressLinear v-if="loading" indeterminate class="mb-5" /><VAlert v-if="error" type="error" variant="tonal" class="mb-5">{{ error }}</VAlert><RouterLink v-for="row in rows" :key="row.id" :to="orderPath(row.tracking_url)" class="order-history-link" @click="open=false"><VSheet border rounded class="pa-5 mb-5"><div class="d-flex justify-space-between ga-3 mb-3"><h3 class="text-subtitle-1">{{$ui("Pesanan #")}}{{ row.id }}</h3><strong>{{ saleMoney(row.total_minor) }}</strong></div><p class="text-body-2 text-medium-emphasis mb-4">{{ row.table_name??$ui('Bawa pulang') }}</p><div class="d-flex ga-3 flex-wrap align-center"><VChip size="small" :color="saleStatusColor(row.status)" variant="tonal">{{$ui(saleStatus(row.status))}}</VChip><span class="text-primary text-body-2">{{$ui("Lanjutkan pesanan")}} <VIcon icon="ri-arrow-right-line" size="16" /></span></div></VSheet></RouterLink><p v-if="!loading&&!rows.length" class="text-body-2 text-medium-emphasis">{{$ui("Belum ada pesanan tersimpan pada perangkat ini.")}}</p></FormDialog></template>

<style scoped>.order-history-link{display:block;text-decoration:none;color:inherit;border-radius:8px}.order-history-link:focus-visible{outline:2px solid rgb(var(--v-theme-primary));outline-offset:3px}</style>
