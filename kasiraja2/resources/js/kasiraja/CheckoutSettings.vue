<script setup lang="ts">
import { apiFetch } from './http';

import {useStoreAccess} from './useStoreAccess';
const {can}=useStoreAccess();
import { ref, watch } from 'vue';
import { VRadio, VRadioGroup } from 'vuetify/components';
import { notify } from './alerts';
const props = defineProps<{ merchant: number }>();
const gatewayReady=ref(false);
const form = ref({ tax_enabled: true, tax_rate: '11', receipt_width: 80, qris_mode: 'manual' }), busy = ref(false), loading = ref(true);
async function api(method = 'GET') { const response = await apiFetch('/api/v1/checkout-settings/' + props.merchant, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' }, body: method === 'PUT' ? JSON.stringify(form.value) : undefined }); const data = await response.json(); if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message); return data; }
watch(() => props.merchant, async () => { loading.value = true; try { const data = await api(); form.value = { ...data, tax_rate: String(data.tax_rate) };gatewayReady.value=data.gateway_ready; } catch (e) { await notify('error', (e as Error).message); } finally { loading.value = false; } }, { immediate: true });
async function save() { busy.value = true; try { await api('PUT'); await notify('success', 'Pengaturan pembayaran tersimpan.'); } catch (e) { await notify('error', (e as Error).message); } finally { busy.value = false; } }
</script>
<template><VProgressLinear v-if="loading" indeterminate /><form v-else @submit.prevent="save"><VRow><VCol cols="12" md="7"><VCard><VCardText><TitleSwitch v-model="form.tax_enabled" :title="$ui('Pajak penjualan')" heading :disabled="busy" class="mb-6" /><NumberInput v-model="form.tax_rate" :label="$ui('Tarif pajak')" suffix="%" :precision="2" min="0" max="100" :disabled="busy || !form.tax_enabled" /><VDivider class="my-6" /><h2 class="text-h6 mb-5">{{$ui("Bill & tiket dapur")}}</h2><VSelect v-model="form.receipt_width" :label="$ui('Lebar kertas cetak')" :items="$uiOptions([{ title: '80 mm', value: 80 }, { title: '58 mm', value: 58 }])" :disabled="busy" /><p class="text-body-2 text-medium-emphasis mt-3">{{$ui("Ukuran ini digunakan bersama untuk cetak bill pesanan dan tiket dapur.")}}</p></VCardText></VCard></VCol><VCol cols="12" md="5"><VCard><VCardTitle>{{$ui("Metode QRIS")}}</VCardTitle><VCardText><VRadioGroup v-model="form.qris_mode" :disabled="busy"><VRadio :label="$ui('QRIS manual · verifikasi bukti oleh kasir')" value="manual" /><VRadio :label="$ui('Xendit · pembayaran otomatis')" value="gateway" :disabled="!gatewayReady" /></VRadioGroup><VBtn to="/subscription" variant="text">{{$ui("Kelola koneksi pembayaran")}}</VBtn></VCardText></VCard></VCol></VRow><div class="d-flex justify-end mt-6"><VBtn type="submit" :loading="busy" :disabled="!can('settings.update')">{{$ui("Simpan pengaturan")}}</VBtn></div></form></template>
