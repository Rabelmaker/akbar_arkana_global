<script setup lang="ts">
import { apiFetch } from './http';

import {ref,onBeforeUnmount} from 'vue';
import FormDialog from './materialize/FormDialog.vue';
import {notify} from './alerts';
const props=defineProps<{url:string}>();const open=ref(false),busy=ref(false),preview=ref('');let pdf:File|undefined;
function endpoint(format:string,download=false){const url=new URL(props.url,location.origin);url.searchParams.set('format',format);if(download)url.searchParams.set('download','1');return url.toString();}
async function show(){open.value=true;busy.value=true;try{const r=await apiFetch(endpoint('png'));if(!r.ok)throw new Error('Struk belum dapat dimuat.');if(preview.value)URL.revokeObjectURL(preview.value);preview.value=URL.createObjectURL(await r.blob());const doc=await apiFetch(endpoint('pdf'));if(doc.ok)pdf=new File([await doc.blob()],'struk.pdf',{type:'application/pdf'});}catch(e){await notify('error',(e as Error).message);}finally{busy.value=false;}}
async function share(){busy.value=true;try{if(!pdf)throw new Error('Tunggu pratinjau struk selesai dimuat.');const file=pdf;if(navigator.canShare?.({files:[file]}))await navigator.share({files:[file],title:'Struk pesanan'});else location.assign(endpoint('pdf',true));}catch(e){if((e as Error).name!=='AbortError')await notify('error',(e as Error).message);}finally{busy.value=false;}}
onBeforeUnmount(()=>{if(preview.value)URL.revokeObjectURL(preview.value);});
</script><template><VBtn prepend-icon="ri-receipt-line" @click="show">{{$ui("Lihat struk")}}</VBtn><FormDialog v-model="open" :title="$ui('Struk pesanan')" :width="620" :busy="busy"><VProgressLinear v-if="busy" indeterminate/><img v-if="preview" :src="preview" alt="Pratinjau struk pesanan" style="display:block;max-width:100%;width:360px;height:auto;margin:20px auto"/><div class="d-flex flex-wrap ga-3 mt-5"><VBtn :href="endpoint('png',true)" variant="tonal" prepend-icon="ri-image-line">{{$ui("Unduh gambar")}}</VBtn><VBtn :href="endpoint('pdf',true)" variant="tonal" prepend-icon="ri-file-pdf-line">{{$ui("Unduh PDF")}}</VBtn><VBtn :loading="busy" prepend-icon="ri-share-line" @click="share">{{$ui("Bagikan")}}</VBtn></div></FormDialog></template>