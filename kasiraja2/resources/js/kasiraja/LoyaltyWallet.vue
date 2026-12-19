<script setup lang="ts">

import { computed, ref, watch } from 'vue';

import { loyaltyRequest, voucherStatus, type LoyaltyWallet, type LoyaltyReward, type LoyaltyVoucher } from './loyaltyApi';

import { saleRequestKey } from './salesApi';

import { useMerchantContext } from './merchantContext';

import { notify, confirmAction } from './alerts';

import { useArrayPagination } from './useArrayPagination';

import ListPagination from './ListPagination.vue';

import FormDialog from './materialize/FormDialog.vue';

const props = withDefaults(defineProps<{ merchant: number; customer: number; pos?: boolean }>(), { pos: false });

const emit = defineEmits<{ use: [voucher: number]; loaded: [wallet: LoyaltyWallet] }>();

const context = useMerchantContext();

const owner = computed(() => context.context?.permissions.includes('merchant.settings.manage'));

function time(value: string, dateOnly = false) { const zone = context.context?.merchants.find(item => item.id === props.merchant)?.timezone ?? 'Asia/Jakarta'; const date = new Date(value.replace(' ', 'T') + 'Z'); return dateOnly ? date.toLocaleDateString('id-ID', { timeZone: zone }) : date.toLocaleString('id-ID', { timeZone: zone }); }

const wallet = ref<LoyaltyWallet>(), rewards = ref<LoyaltyReward[]>([]), tab = ref('vouchers'), busy = ref(false), loading = ref(false), error = ref('');

const history = ref<{ id: number; delta: number; balance: number; note: string; created_at: string }[]>([]), page = ref(1), last = ref(1), size = ref(10), voucherPage = ref(1), voucherSize = ref(10);

const { listRows, listPage, listLast, listSize } = useArrayPagination(rewards);

const activationUrl = ref('');

async function activatePin() { if (!await confirmAction('Atur PIN pelanggan', 'Pastikan identitas pelanggan. Tautan ini mengizinkan penggantian PIN dan berlaku 15 menit untuk satu penggunaan.')) return; try { activationUrl.value=(await loyaltyRequest(props.merchant, 'customers/' + props.customer + '/pin-activation', 'POST', {})).url; } catch(e) { await notify('error', (e as Error).message); } }

const correction = ref(false), reason = ref(''), delta = ref(''), revokeTarget = ref<LoyaltyVoucher>();

let actionKey = '', actionSignature = '';

function key(body: object) { const signature = JSON.stringify(body); if (signature !== actionSignature) { actionSignature = signature; actionKey = saleRequestKey(); } return actionKey; }

async function load() { loading.value = true; try { wallet.value = await loyaltyRequest(props.merchant, 'customers/' + props.customer + '?voucher_page=' + voucherPage.value + '&per_page=' + voucherSize.value); emit('loaded', wallet.value!); rewards.value = (await loyaltyRequest(props.merchant, 'rewards')).rewards; error.value = ''; } catch (e) { error.value = (e as Error).message; } finally { loading.value = false; } }

async function loadHistory(target = 1) { try { const data = await loyaltyRequest(props.merchant, 'customers/' + props.customer + '/entries?page=' + target + '&per_page=' + size.value); history.value = data.data; page.value = data.current_page; last.value = data.last_page; } catch (e) { await notify('error', (e as Error).message); } }

watch(() => [props.merchant, props.customer], () => { wallet.value = undefined; voucherPage.value = 1; tab.value = 'rewards'; actionSignature = ''; void load(); void loadHistory(); }, { immediate: true });

async function redeem(reward: LoyaltyReward) { if (busy.value || !await confirmAction('Tukar hadiah', 'Tukar ' + reward.point_cost + ' poin untuk ' + reward.name + '?')) return; busy.value = true; const body = { promotion_id: reward.id }; try { await loyaltyRequest(props.merchant, 'customers/' + props.customer + '/redemptions', 'POST', { ...body, request_id: key(body) }); actionSignature = ''; await load(); await loadHistory(); tab.value = 'vouchers'; await notify('success', 'Poin ditukar. Voucher hadiah sudah tersedia.'); } catch (e) { await notify('error', (e as Error).message); } finally { busy.value = false; } }

function adjust(voucher?: LoyaltyVoucher) { revokeTarget.value = voucher; reason.value = ''; delta.value = ''; actionSignature = ''; correction.value = true; }

async function saveCorrection() { busy.value = true; const body = revokeTarget.value ? { reason: reason.value } : { reason: reason.value, delta: delta.value }; const endpoint = revokeTarget.value ? 'vouchers/' + revokeTarget.value.id + '/revoke' : 'customers/' + props.customer + '/adjustments'; try { await loyaltyRequest(props.merchant, endpoint, 'POST', { ...body, request_id: key({ endpoint, ...body }) }); correction.value = false; actionSignature = ''; await load(); await loadHistory(); await notify('success', 'Perubahan poin tercatat.'); } catch (e) { await notify('error', (e as Error).message); } finally { busy.value = false; } }

</script>

<template>

<VProgressLinear v-if="loading" indeterminate /><VAlert v-if="error" type="error" variant="tonal">{{ error }}</VAlert>

<template v-if="wallet"><div class="mb-6"><VBtn variant="tonal" size="small" prepend-icon="ri-key-line" @click="activatePin">{{$ui("Aktivasi / ganti PIN")}}</VBtn><VTextField v-if="activationUrl" :model-value="activationUrl" :label="$ui('Tautan satu kali · berlaku 15 menit')" readonly class="mt-5" @focus="($event.target as HTMLInputElement).select()" /></div>

    <VSheet border rounded class="wallet-summary pa-5 mb-6"><div class="d-flex justify-space-between align-center ga-4 flex-wrap"><div class="d-flex align-center ga-4"><VAvatar color="primary" variant="tonal" size="48"><VIcon icon="ri-user-heart-line" /></VAvatar><div><h3 class="text-h6">{{ wallet.customer.name }}</h3><p class="text-body-2 text-medium-emphasis mb-0">{{ wallet.customer.phone }}</p></div></div><div class="d-flex align-center ga-4"><div class="text-end"><span class="text-caption text-medium-emphasis">{{$ui("Poin tersedia")}}</span><p class="text-h5 font-weight-medium mb-0" :class="wallet.balance < 0 ? 'text-error' : 'text-primary'">{{ $number(wallet.balance) }}</p></div><VBtn v-if="owner && !pos" icon="ri-edit-box-line" variant="tonal" size="small" :aria-label="$ui('Koreksi poin')" @click="adjust()" /></div></div></VSheet>

    <VAlert v-if="wallet.balance < 0" type="warning" variant="tonal" class="mb-5">{{$ui("Poin perlu dipulihkan. Penukaran dan voucher hadiah ditahan.")}}</VAlert>

    <VTabs v-model="tab" class="loyalty-wallet-tabs mb-6" grow><VTab value="vouchers" prepend-icon="ri-coupon-3-line">{{$ui("Voucher")}}</VTab><VTab value="history" prepend-icon="ri-history-line">{{$ui("Riwayat poin")}}</VTab></VTabs>

    <div v-if="tab === 'vouchers'"><h3 class="text-subtitle-1 mb-4">{{$ui("Tukar poin menjadi voucher")}}</h3><VRow><VCol v-for="reward in listRows" :key="reward.id" cols="12" sm="6"><VSheet border rounded class="reward-card pa-5"><VAvatar color="primary" variant="tonal" rounded class="mb-4"><VIcon :icon="reward.type === 'free_product' ? 'ri-restaurant-line' : 'ri-coupon-3-line'" /></VAvatar><h3 class="text-subtitle-1 font-weight-medium mb-2">{{ reward.name }}</h3><p class="text-body-2 text-medium-emphasis mb-4">{{ reward.valid_days ? $ui('Berlaku ') + reward.valid_days + ' hari sejak ditukar' : $ui('Tanpa kedaluwarsa') }}</p><div class="d-flex justify-space-between align-center ga-3 mt-auto"><strong class="text-primary">{{ $number(reward.point_cost) }} {{$ui("poin")}}</strong><VBtn size="small" variant="tonal" :disabled="busy || !wallet.rule.enabled || wallet.balance < reward.point_cost" @click="redeem(reward)">{{$ui("Tukar")}}</VBtn></div></VSheet></VCol></VRow><div v-if="!rewards.length" class="text-center pa-8"><VIcon icon="ri-gift-line" size="40" color="secondary" /><p class="text-body-2 text-medium-emphasis mt-4">{{$ui("Belum ada hadiah yang tersedia.")}}</p></div><ListPagination v-model="listPage" v-model:page-size="listSize" :length="listLast" /></div>

    <div v-if="tab === 'vouchers'"><h3 class="text-subtitle-1 my-5">{{$ui("Voucher milik pelanggan")}}</h3><VRow><VCol v-for="voucher in wallet.vouchers" :key="voucher.id" cols="12" sm="6"><VSheet border rounded class="reward-card pa-5"><div class="d-flex align-center justify-space-between ga-3 mb-4"><VIcon icon="ri-coupon-3-line" color="primary" /><VChip size="small" :color="voucher.status === 'available' ? 'success' : 'secondary'" variant="tonal">{{ voucherStatus(voucher.status) }}</VChip></div><h3 class="text-subtitle-1 font-weight-medium mb-1">{{ voucher.name }}</h3><p class="text-caption text-medium-emphasis mb-3">{{ voucher.code }}</p><p class="text-body-2 mb-4">{{ voucher.expires_at ? $ui('Berlaku sampai ') + time(voucher.expires_at, true) : $ui('Tanpa kedaluwarsa') }}</p><div class="d-flex ga-3 mt-auto"><VBtn v-if="pos && voucher.status === 'available'" variant="tonal" size="small" :disabled="busy || wallet.balance < 0" @click="emit('use', voucher.id)">{{$ui("Gunakan voucher")}}</VBtn><VBtn v-if="owner && !pos && voucher.status === 'available'" icon="ri-close-circle-line" :aria-label="$ui('Batalkan hadiah')" variant="text" color="error" size="small" :disabled="busy" @click="adjust(voucher)" /></div></VSheet></VCol></VRow><p v-if="!wallet.vouchers.length" class="text-medium-emphasis text-center pa-8">{{$ui("Belum ada voucher hadiah.")}}</p><ListPagination :model-value="voucherPage" :length="wallet.voucher_last ?? 1" :page-size="voucherSize" @update:model-value="voucherPage = $event; load()" @update:page-size="voucherSize = $event; voucherPage = 1; load()" /></div>

    <div v-if="tab === 'history'"><VTable class="d-none d-sm-block"><thead><tr><th>{{$ui("No.")}}</th><th>{{$ui("Aktivitas")}}</th><th class="text-end">{{$ui("Perubahan")}}</th><th class="text-end">{{$ui("Poin akhir")}}</th></tr></thead><tbody><tr v-for="(entry, index) in history" :key="entry.id"><td>{{ (page - 1) * size + index + 1 }}</td><td><p class="mb-1 py-2">{{ entry.note }}</p><p class="text-caption text-medium-emphasis mb-2">{{ time(entry.created_at) }}</p></td><td class="text-end text-no-wrap" :class="entry.delta < 0 ? 'text-error' : 'text-success'">{{ entry.delta > 0 ? '+' : '' }}{{ $number(entry.delta) }}</td><td class="text-end">{{ $number(entry.balance) }}</td></tr></tbody></VTable><VExpansionPanels class="d-sm-none" variant="accordion"><VExpansionPanel v-for="entry in history" :key="entry.id" elevation="0"><VExpansionPanelTitle><div><p class="mb-1">{{ entry.note }}</p><small :class="entry.delta < 0 ? 'text-error' : 'text-success'">{{ entry.delta > 0 ? '+' : '' }}{{ $number(entry.delta) }} {{$ui("poin")}}</small></div></VExpansionPanelTitle><VExpansionPanelText>{{ time(entry.created_at) }}<p class="mt-2 mb-0">{{$ui("Poin akhir")}} {{ $number(entry.balance) }}</p></VExpansionPanelText></VExpansionPanel></VExpansionPanels><p v-if="!history.length" class="text-center text-medium-emphasis pa-8">{{$ui("Belum ada riwayat poin.")}}</p><ListPagination :model-value="page" :length="last" :page-size="size" @update:model-value="loadHistory" @update:page-size="size = $event; loadHistory(1)" /></div>

</template><FormDialog v-model="correction" :title="$ui((revokeTarget ? 'Batalkan hadiah' : 'Koreksi poin'))" :busy="busy" :width="560"><form @submit.prevent="saveCorrection"><NumberInput v-if="!revokeTarget" v-model="delta" :signed="true" :precision="0" :label="$ui('Perubahan poin')" min="-1000000000" max="1000000000" required class="mb-5" /><VTextarea v-model="reason" :label="$ui('Catatan')" required maxlength="500" rows="3" /><div class="d-flex justify-end ga-3 mt-5"><VBtn variant="tonal" color="secondary" @click="correction = false" :disabled="busy">{{$ui("Batal")}}</VBtn><VBtn type="submit" :loading="busy">{{$ui("Simpan koreksi")}}</VBtn></div></form></FormDialog></template>



<style scoped>

.wallet-summary { background: rgba(var(--v-theme-primary), .035); }

.reward-card { height: 100%; display: flex; flex-direction: column; }



:deep(.v-tab) { min-width: 0; padding-inline: 10px; }

@media(max-width: 599px) { :deep(.v-tab) { font-size: 12px; padding-inline: 8px; } }

@media(max-width: 599px) {

.loyalty-wallet-tabs { height: auto !important; }

.loyalty-wallet-tabs :deep(.v-slide-group__container) { display: block; contain: none; overflow: visible; }

.loyalty-wallet-tabs :deep(.v-slide-group__content) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); width: 100%; transform: none !important; }

.loyalty-wallet-tabs :deep(.v-slide-group__prev), .loyalty-wallet-tabs :deep(.v-slide-group__next) { display: none; }

.loyalty-wallet-tabs :deep(.v-tab) { width: 100%; height: 44px; }

}

</style>

