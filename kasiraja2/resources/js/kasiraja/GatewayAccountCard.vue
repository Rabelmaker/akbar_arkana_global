<script setup lang="ts">
import { ref } from 'vue';
import { customerApi } from './customerApi';
import { usePreferences } from './preferences';
const props = defineProps<{ account?: { business_id?: string; status: string } | null; gatewayReady: boolean; mode: string }>();
const emit = defineEmits<{ updated: [] }>();
const { t } = usePreferences();
const entity = ref('INDIVIDUAL'), consent = ref(false), busy = ref(false), error = ref('');
async function connect(refresh = false) {
    if (busy.value || !props.gatewayReady || (!refresh && !consent.value)) return;
    busy.value = true; error.value = '';
    try {
        await customerApi('/api/v1/billing/account' + (refresh ? '/refresh' : ''), refresh ? {} : { entity_type: props.mode === 'test' ? 'CORPORATION' : entity.value, consent: consent.value }, 'POST');
        emit('updated');
    } catch (e) { error.value = (e as Error).message; }
    finally { busy.value = false; }
}
</script>
<template>
    <VCard class="mt-6" data-testid="gateway-account">
        <VCardText class="pa-6">
            <div class="d-flex flex-wrap align-center justify-space-between ga-3 mb-4"><h2 class="text-h6">{{ t('Pembayaran QRIS toko', 'Store QRIS payments') }}</h2><VChip size="small" :color="mode === 'test' ? 'info' : 'success'">{{ mode === 'test' ? 'Xendit Test Mode' : 'Xendit Live Mode' }}</VChip></div>
            <p class="text-body-2 text-medium-emphasis mb-5">{{ t('Pembayaran penjualan toko diproses melalui subakun usaha yang terhubung. Tagihan langganan tetap dibayarkan ke akun platform rejify.', 'Store sales are processed through a connected business sub-account. Subscription invoices are paid to the rejify platform account.') }}</p>
            <VAlert v-if="error" type="error" variant="tonal" class="mb-5" role="alert">{{ error }}</VAlert>
            <VAlert v-if="!gatewayReady" type="info" variant="tonal">{{ t('Koneksi Xendit sedang disiapkan oleh platform. Anda tetap dapat mencoba fitur toko dengan data contoh.', 'Xendit is being configured by the platform. You can still explore store features with sample data.') }}</VAlert>
            <template v-else-if="account?.business_id">
                <VChip class="mb-4" :color="account.status === 'LIVE' ? 'success' : 'warning'">{{ account.status === 'LIVE' ? mode === 'test' ? t('Akun uji siap', 'Test account ready') : t('Akun siap', 'Account ready') : account.status }}</VChip>
                <p v-if="mode === 'test'" class="text-body-2 mb-5">{{ t('Akun uji tidak memproses dana nyata. Status LIVE dari API v3 tetap merupakan akun test selama Test Mode digunakan.', 'Test accounts do not process real funds. The v3 API LIVE status still represents a test account while Test Mode is used.') }}</p>
                <div class="d-flex flex-wrap ga-3"><VBtn to="/merchant/settings" :disabled="account.status !== 'LIVE'">{{ t('Atur metode QRIS', 'Configure QRIS method') }}</VBtn><VBtn variant="tonal" :loading="busy" @click="connect(true)">{{ t('Periksa status akun', 'Check account status') }}</VBtn></div>
            </template>
            <form v-else class="d-flex flex-column ga-4" @submit.prevent="connect()">
                <p v-if="mode === 'test'" class="text-body-2">{{ t('Subakun test dibuat sebagai perusahaan uji tanpa mengirim undangan email. Tidak ada verifikasi usaha live atau dana nyata pada langkah ini.', 'Test sub-accounts use a test corporation without sending email invitations. This step does not activate a live business or real funds.') }}</p>
                <VSelect v-else v-model="entity" :label="t('Jenis badan usaha', 'Business entity type')" :items="[{title:t('Perorangan','Individual'),value:'INDIVIDUAL'},{title:t('Perusahaan','Corporation'),value:'CORPORATION'},{title:t('Usaha perseorangan','Sole proprietorship'),value:'SOLE_PROPRIETORSHIP'},{title:t('Kemitraan','Partnership'),value:'PARTNERSHIP'},{title:t('Organisasi nirlaba','Non-profit'),value:'NON_PROFIT'},{title:t('Koperasi','Cooperative'),value:'COOPERATIVE'}]" :disabled="busy" hide-details />
                <VCheckbox v-model="consent" :label="t('Saya setuju menghubungkan akun pembayaran untuk toko ini.', 'I agree to connect a payment account for this store.')" :disabled="busy" hide-details />
                <div class="d-flex justify-end"><VBtn type="submit" :disabled="!consent" :loading="busy">{{ t('Hubungkan akun Xendit', 'Connect Xendit account') }}</VBtn></div>
            </form>
        </VCardText>
    </VCard>
</template>
