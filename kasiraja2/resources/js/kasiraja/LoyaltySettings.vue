<script setup lang="ts">
import {useStoreAccess} from './useStoreAccess';
const {can}=useStoreAccess();
import { computed, ref, watch } from 'vue';
import { loyaltyRequest } from './loyaltyApi';
import { notify } from './alerts';
const props = defineProps<{ merchant: number }>();
const example = ref('100000');
const earned = computed(() => !form.value.enabled ? 0 : Number(example.value) > 0 && Number(example.value) >= Number(form.value.minimum) ? (form.value.mode === 'fixed' ? Number(form.value.points) : Math.floor(Number(example.value) / Math.max(1, Number(form.value.step))) * Number(form.value.points)) : 0);
const loading = ref(false), busy = ref(false);
const form = ref({ enabled: false, mode: 'fixed', points: '1', step: '10000', minimum: '0' });
watch(() => props.merchant, async () => { loading.value = true; try { const data = await loyaltyRequest(props.merchant, 'settings'); form.value = { enabled: data.enabled, mode: data.mode, points: String(data.points), step: String(data.step_minor / 100), minimum: String(data.minimum_minor / 100) }; } catch (e) { await notify('error', (e as Error).message); } finally { loading.value = false; } }, { immediate: true });
async function save() { busy.value = true; try { await loyaltyRequest(props.merchant, 'settings', 'PUT', form.value); await notify('success', 'Pengaturan poin tersimpan.'); } catch (e) { await notify('error', (e as Error).message); } finally { busy.value = false; } }
</script>
<template><VProgressLinear v-if="loading" indeterminate /><form v-else @submit.prevent="save"><VRow><VCol cols="12" md="7"><VCard><VCardText><TitleSwitch v-model="form.enabled" :title="$ui('Program poin pelanggan')" :class="{ 'program-off': !form.enabled }" :disabled="busy" heading class="mb-6" /><VSelect v-model="form.mode" :label="$ui('Metode perolehan')" :items="$uiOptions([{ title: 'Tetap per transaksi', value: 'fixed' }, { title: 'Per kelipatan belanja', value: 'amount' }])" :disabled="busy || !form.enabled" class="mb-6" /><VRow><VCol cols="12" sm="6"><NumberInput v-model="form.points" :precision="0" :label="$ui((form.mode === 'fixed' ? 'Poin per transaksi' : 'Poin per kelipatan'))" min="1" max="1000000" required :disabled="busy || !form.enabled" /></VCol><VCol v-if="form.mode === 'amount'" cols="12" sm="6"><NumberInput v-model="form.step" :label="$ui('Kelipatan belanja')" prefix="Rp" min="1" required :disabled="busy || !form.enabled" /></VCol><VCol cols="12" sm="6"><NumberInput v-model="form.minimum" :label="$ui('Minimum belanja')" prefix="Rp" min="0" required :disabled="busy || !form.enabled" /></VCol></VRow></VCardText></VCard></VCol><VCol cols="12" md="5"><VCard><VCardTitle>{{$ui("Simulasi perolehan")}}</VCardTitle><VCardText><NumberInput v-model="example" :label="$ui('Nilai belanja')" prefix="Rp" min="0" :disabled="!form.enabled" /><VSheet border rounded class="pa-5 mt-5 text-primary"><p class="text-body-2 mb-1">{{$ui("Poin yang diperoleh")}}</p><strong class="text-h4">{{ $number(earned) }}</strong><span class="ml-2">{{$ui("poin")}}</span></VSheet></VCardText></VCard></VCol></VRow><div class="d-flex justify-end mt-6"><VBtn type="submit" :loading="busy" :disabled="!can('loyalty.settings')">{{$ui("Simpan aturan poin")}}</VBtn></div></form></template>

<style scoped>.disabled-copy { opacity: .5; } .program-off :deep(label) { color: rgba(var(--v-theme-on-surface), .4); }</style>
