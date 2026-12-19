<script setup lang="ts">
import { ref, watch } from 'vue';
import FormDialog from './materialize/FormDialog.vue';
import { platformRequest } from './platformApi';
import { saleMoney, saleRequestKey } from './salesApi';
const props = defineProps<{ payment: number | null }>();
const emit = defineEmits<{ close: []; saved: [] }>();
type Preview = { payment: { amount_minor: number; reference: string }; restore: { status: string; ends_at: string | null }; plan_name: string; commission: { amount_minor: number; status: string } | null };
const preview = ref<Preview>(), error = ref(''), loading = ref(false), busy = ref(false);
const reference = ref(''), reason = ref(''), confirmed = ref(false);
let key = '', version = 0;
watch(() => props.payment, async id => {
    const current = ++version; preview.value = undefined; error.value = ''; reference.value = ''; reason.value = ''; confirmed.value = false; key = saleRequestKey();
    if (!id) return;
    loading.value = true;
    try { const data = await platformRequest(`subscription-payments/${id}/reversal-preview`); if (current === version) preview.value = data; }
    catch (e) { if (current === version) error.value = (e as Error).message; }
    finally { if (current === version) loading.value = false; }
});
async function save() {
    if (busy.value || !preview.value || !confirmed.value) return;
    busy.value = true; error.value = '';
    try { await platformRequest(`subscription-payments/${props.payment}/reverse`, 'POST', { request_key: key, reference: reference.value, reason: reason.value, confirmed: confirmed.value }); emit('saved'); }
    catch (e) { error.value = (e as Error).message; }
    finally { busy.value = false; }
}
</script>
<template>
    <FormDialog modern :model-value="payment !== null" :title="$ui('Koreksi / refund penuh')" :busy="busy" :width="620" @update:model-value="!$event && emit('close')">
        <VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memeriksa pembayaran')" class="mb-5" />
        <VAlert v-if="error" type="error" variant="tonal" class="mb-5" role="alert">{{ error }}</VAlert>
        <form v-if="preview" @submit.prevent="save">
            <VAlert type="warning" variant="tonal" class="mb-5">{{$ui("Masa aktif dikembalikan ke kondisi sebelum pembayaran ini. Riwayat pembayaran tetap disimpan. Halaman ini mencatat refund yang sudah dilakukan manual.")}}</VAlert>
            <dl class="record-details mb-5"><dt>{{$ui("Pembayaran asal")}}</dt><dd>{{ preview.payment.reference }}</dd><dt>{{$ui("Refund penuh")}}</dt><dd class="text-h6">{{ saleMoney(preview.payment.amount_minor) }}</dd><dt>{{$ui("Paket dipulihkan")}}</dt><dd>{{ preview.plan_name }}</dd><dt>{{$ui("Status dipulihkan")}}</dt><dd>{{ ({ active: 'Aktif', trial: 'Uji coba', inactive: 'Nonaktif' } as Record<string, string>)[preview.restore.status] ?? preview.restore.status }}</dd><dt>{{$ui("Berlaku hingga")}}</dt><dd>{{ preview.restore.ends_at ? new Date(preview.restore.ends_at.replace(' ', 'T') + 'Z').toLocaleString('id-ID') : $ui('Tanpa batas waktu') }}</dd></dl>
            <VAlert v-if="preview.commission?.status === 'pending'" type="info" variant="tonal" class="mb-5">{{$ui("Komisi referral")}} {{ saleMoney(preview.commission.amount_minor) }} {{$ui("yang belum dibayar ikut dibatalkan.")}}</VAlert>
            <VTextField v-model="reference" :label="$ui('Referensi bukti refund / koreksi')" required maxlength="120" class="mb-4" />
            <VTextarea v-model="reason" :label="$ui('Alasan koreksi')" required maxlength="255" rows="3" class="mb-3" />
            <VCheckbox v-model="confirmed" :label="$ui((preview.payment.amount_minor ? 'Saya telah memeriksa pengembalian dana penuh ke pelanggan' : 'Saya telah memeriksa pembatalan aktivasi gratis ini'))" />
            <div class="d-flex justify-end flex-wrap ga-3 mt-6"><VBtn variant="tonal" color="secondary" :disabled="busy" @click="emit('close')">{{$ui("Batal")}}</VBtn><VBtn type="submit" color="error" :loading="busy" :disabled="!confirmed">{{$ui("Catat pembalikan")}}</VBtn></div>
        </form>
        <VBtn v-else-if="!loading" variant="tonal" @click="emit('close')">{{$ui("Tutup")}}</VBtn>
    </FormDialog>
</template>
