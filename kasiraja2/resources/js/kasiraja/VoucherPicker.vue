<script setup lang="ts">
import {ref,watch} from 'vue';
import {confirmAction} from './alerts';
const props=defineProps<{code:string;voucher:number|null;vouchers?:{id:number;name:string;status?:string}[];disabled?:boolean}>();
const emit=defineEmits<{'update:code':[string];'update:voucher':[number|null]}>();
const draft=ref(props.code),applying=ref(false);
watch(()=>props.code,value=>draft.value=value);
async function apply(code:string,voucher:number|null){
 if(applying.value||props.disabled)return;
 applying.value=true;
 try{
  if((code.trim()||voucher)&&!await confirmAction('Gunakan voucher?','Voucher menggantikan seluruh harga diskon otomatis pada transaksi ini. Potongan tidak digabung. Harga akhir akan diperiksa kembali.','Gunakan voucher'))return;
  draft.value=code.trim().toUpperCase();emit('update:voucher',voucher);emit('update:code',code.trim().toUpperCase());
 }finally{applying.value=false;}
}
</script>
<template><VSheet border rounded class="pa-4">
 <div class="d-flex align-center ga-2 mb-3"><VIcon icon="ri-price-tag-3-line" color="success"/><strong>{{code||voucher?$ui('Voucher digunakan'):$ui('Punya voucher?')}}</strong></div>
 <p class="text-body-2 mb-4">{{code||voucher?$ui('Voucher menggantikan diskon produk. Hapus voucher untuk kembali ke diskon otomatis.'):$ui('Masukkan kode atau pilih voucher Anda. Diskon otomatis akan digantikan setelah Anda menyetujuinya.')}}</p>
 <div class="voucher-entry"><VTextField v-model="draft" :label="$ui('Kode voucher (opsional)')" maxlength="50" hide-details :disabled="disabled||applying" @keydown.enter.prevent="apply(draft,null)"/><VBtn variant="tonal" :disabled="disabled||!draft.trim()" :loading="applying" @click="apply(draft,null)">{{$ui("Terapkan")}}</VBtn></div>
 <VSelect v-if="vouchers?.some(v=>!v.status||v.status==='available')" :model-value="voucher" :items="$uiOptions(vouchers.filter(v=>!v.status||v.status==='available'))" item-title="name" item-value="id" :label="$ui('Atau gunakan voucher saya')" :disabled="disabled||applying" class="mt-4" hide-details @update:model-value="apply('', $event)"/>
 <VBtn v-if="code||voucher" size="small" variant="text" class="mt-3" :disabled="disabled" @click="apply('',null)">{{$ui("Hapus voucher")}}</VBtn>
</VSheet></template>
<style scoped>.voucher-entry{display:flex;align-items:center;gap:12px}.voucher-entry .v-input{min-width:0;flex:1}</style>
