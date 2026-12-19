<script setup lang="ts">
import {usePreferences} from './preferences';
import GiftRulesEditor from './GiftRulesEditor.vue';
import { apiFetch } from './http';

import {useStoreAccess} from './useStoreAccess';
const {can}=useStoreAccess();
import { useLiveFilters } from './useLiveFilters';
import ListPagination from './ListPagination.vue';
import { computed, ref, watch } from 'vue';
import { useMerchantContext } from './merchantContext';
import FormDialog from './materialize/FormDialog.vue';
import { notify, confirmDelete } from './alerts';
import { saleMoney } from './salesApi';

const pageSize = ref(10);

type Promotion = {
    gift_rules?:any; id: number; issuance_mode: 'public' | 'points'; point_cost: number; valid_days: number | null; reward_product_id: number | null; reward_variant_id: number | null; product_scope: 'all' | 'selected'; product_ids: number[]; name: string; code: string | null; type: string; value: string; min_purchase: string;
    max_discount: string | null; max_uses: number | null; used_count: number;
    start_date: string | null; end_date: string | null; is_active: boolean; archived: boolean;
};
const props = defineProps<{ kind: 'discounts' | 'vouchers' }>();
const context = useMerchantContext();
const merchant = computed(() => context.context?.active_merchant_id);
const title = computed(() => props.kind === 'discounts' ? 'Diskon' : 'Voucher');
const rows = ref<Promotion[]>([]);
const search = ref('');
const page = ref(1);
const last = ref(1);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const dialogError = ref('');
const timezone = ref('Asia/Jakarta');
const open = ref(false);
const archiving = ref(false);
const selected = ref<Promotion>();
const products = ref<{ id: number; name: string; has_variants: boolean; variants: { id: number; name: string }[] }[]>([]), productSearch = ref('');
const defaultGifts=()=>({scope:'selected',category_ids:[],minimum_price:null,maximum_price:null,mode:'fixed',quantity:1,cap:1,candidates:[] as any[]});
const categories=ref<any[]>([]);
const blank = () => ({ gift_rules:defaultGifts(), issuance_mode: 'public' as 'public' | 'points', point_cost: '' as string | number, valid_days: '30' as string | number, no_expiry: false, reward_product_id: null as number | null, reward_variant_id: null as number | null, product_scope: 'selected' as 'all' | 'selected', product_ids: [] as number[], name: '', code: '', type: 'percentage', value: '', min_purchase: '0', max_discount: '', max_uses: '' as number | string, start_date: '', end_date: '', is_active: true });
const form = ref(blank());
let version = 0;
async function request(path = '', method = 'GET', body?: object) {
    const response = await apiFetch('/api/v1/promotions/' + merchant.value + '/' + props.kind + path, {
        method, headers: { Accept: 'application/json', 'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = response.status === 204 ? {} : await response.json();
    if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Permintaan gagal. Coba lagi.');
    return data;
}
async function load(target = 1) {
    const current = ++version;
    if (!merchant.value) return;
    loading.value = true; error.value = '';
    try {
        const data = await request('?' + new URLSearchParams({ per_page: String(pageSize.value), search: search.value, page: String(target) }));
        if (current !== version) return;
        rows.value = data.records.data; page.value = data.records.current_page; last.value = data.records.last_page;
        timezone.value = data.timezone;
    } catch (failure) { if (current === version) error.value = (failure as Error).message; }
    finally { if (current === version) loading.value = false; }
}
watch([merchant, () => props.kind], () => { open.value = false; rows.value = []; search.value = ''; void load(); }, { immediate: true });
function edit(row?: Promotion, archive = false) {
    selected.value = row; archiving.value = archive; dialogError.value = '';
    form.value = row ? { gift_rules:row.gift_rules?JSON.parse(JSON.stringify(row.gift_rules)):{...defaultGifts(),candidates:row.reward_product_id?[{product_id:row.reward_product_id,variant_id:row.reward_variant_id,addon_ids:[],quantity:1}]:[]}, issuance_mode: row.issuance_mode, point_cost: row.point_cost || '', valid_days: row.valid_days ?? '30', no_expiry: row.valid_days === null, reward_product_id: row.reward_product_id, reward_variant_id: row.reward_variant_id, product_scope: row.product_scope, product_ids: [...row.product_ids], name: row.name, code: row.code ?? '', type: row.type, value: row.value,
        min_purchase: row.min_purchase, max_discount: row.max_discount ?? '', max_uses: row.max_uses ?? '',
        start_date: row.start_date ?? '', end_date: row.end_date ?? '', is_active: row.is_active } : blank();
    open.value = true; void findProducts();
}
async function save() {
    if (saving.value) return;
    saving.value = true; dialogError.value = '';
    try {
        if (archiving.value && selected.value) await request('/' + selected.value.id + '/archive', 'PATCH', { archived: !selected.value.archived });
        else {
            const { code, ...fields } = form.value; 
            const money = (value: string) => value.trim().replace(',', '.');
            await request(selected.value ? '/' + selected.value.id : '', selected.value ? 'PUT' : 'POST', {
                ...fields, gift_rules:form.value.type==='free_product'?form.value.gift_rules:null, point_cost: form.value.issuance_mode === 'points' ? Number(form.value.point_cost) : null, valid_days: form.value.no_expiry ? null : Number(form.value.valid_days), ...(props.kind === 'vouchers' ? { code: form.value.issuance_mode === 'points' ? null : code.trim().toUpperCase() } : {}),
                value: form.value.type === 'free_product' ? '0' : money(form.value.value), min_purchase: money(form.value.min_purchase),
                max_discount: form.value.max_discount ? money(form.value.max_discount) : null,
                max_uses: form.value.max_uses === '' ? null : Number(form.value.max_uses),
                start_date: form.value.start_date || null, end_date: form.value.end_date || null,
            });
        }
        open.value = false; await load(page.value); await notify('success', 'Promosi berhasil disimpan.');
    } catch (failure) { dialogError.value = (failure as Error).message; }
    finally { saving.value = false; }
}
let productVersion = 0;
async function findProducts() {
    if (!merchant.value) return;
    const current = ++productVersion;
    const params = new URLSearchParams({ q: productSearch.value });
    if (form.value.reward_product_id) params.append('ids[]', String(form.value.reward_product_id));
    form.value.gift_rules.candidates.forEach(c=>{if(c.product_id)params.append('ids[]',String(c.product_id));});
    form.value.product_ids.forEach(id => params.append('ids[]', String(id)));
    try { const data = await request('/products?' + params); if (current === productVersion){products.value = data.products;categories.value=data.categories??[];} }
    catch (failure) { await notify('error', (failure as Error).message); }
}
async function remove(row: Promotion) {
    if (saving.value || !await confirmDelete('Hapus ' + row.name + '?')) return;
    saving.value = true;
    try { await request('/' + row.id, 'DELETE'); await load(page.value); await notify('success', 'Promosi dihapus.'); }
    catch (failure) { await notify('error', (failure as Error).message); }
    finally { saving.value = false; }
}
useLiveFilters([productSearch], () => findProducts());
const amount = (row: Promotion) => row.type === 'free_product' ? usePreferences().uiText('Gratis')+' '+(row.gift_rules?.quantity??1)+' '+usePreferences().uiText('produk') : row.type === 'percentage' ? Number(row.value) + '%' : saleMoney(Math.round(Number(row.value) * 100));
const status = (row: Promotion) => row.archived ? 'Diarsipkan' : !row.is_active ? 'Nonaktif'
    : row.max_uses !== null && row.used_count >= row.max_uses ? 'Kuota habis' : 'Aktif';
const period = (value: string | null) => value ? value.replace('T', ' · ') : 'Tanpa batas';

useLiveFilters([search], () => load());
</script>

<template>
    <div class="page-heading"><h1 class="text-h5 font-weight-medium">{{$ui(title)}}</h1><VBtn prepend-icon="ri-add-line" :disabled="(loading || !merchant) || !can(kind+'.create')" @click="edit()">{{$ui("Tambah")}} {{ title.toLowerCase() }}</VBtn></div>
    <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
    <VCard>
        <VCardText class="list-toolbar"><form class="list-search" role="search" @submit.prevent="load()"><VTextField v-model="search" :label="$ui('Cari nama atau kode')" prepend-inner-icon="ri-search-line" maxlength="150" /></form><span class="text-body-2 text-medium-emphasis">{{$ui("Zona waktu")}} {{ timezone }}</span></VCardText>
        <VDivider /><VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memuat promosi')" />
        <VTable v-if="rows.length" class="d-none d-md-block"><thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th><th>{{$ui("Nama")}}</th><th>{{$ui("Potongan")}}</th><th>{{$ui("Penggunaan")}}</th><th>{{$ui("Status")}}</th><th class="text-end">{{$ui("Aksi")}}</th></tr></thead><tbody>
            <tr v-for="(row, rowIndex) in rows" :key="row.id"><td class="row-number">{{ $number((page - 1) * pageSize + rowIndex + 1) }}</td><td><span class="font-weight-medium">{{ row.name }}</span><VChip v-if="row.issuance_mode === 'points'" color="primary" variant="tonal" size="x-small" class="ml-2">{{ $number(row.point_cost) }} {{$ui("poin")}}</VChip><div v-if="row.code" class="text-body-2 text-medium-emphasis">{{ row.code }}</div><div class="text-body-2 text-medium-emphasis">{{ row.product_scope === 'all' ? $ui('Semua produk') : $number(row.product_ids.length) + ' produk tertentu' }}</div></td><td>{{ amount(row) }}<div class="text-body-2 text-medium-emphasis">{{$ui("Min.")}} {{ saleMoney(Math.round(Number(row.min_purchase) * 100)) }}</div></td><td>{{ row.used_count }} / {{ row.max_uses ?? '∞' }}</td><td><VChip :color="status(row) === 'Aktif' ? 'success' : 'secondary'" label size="small">{{$ui(status(row))}}</VChip></td><td class="text-end"><VBtn icon="ri-edit-line" :aria-label="$ui('Ubah promosi')" variant="text" color="secondary" size="small" @click="edit(row)" :disabled="!can(kind+'.update')" /><VBtn :icon="row.archived ? 'ri-refresh-line' : 'ri-archive-line'" :aria-label="$ui((row.archived ? 'Pulihkan promosi' : 'Arsipkan promosi'))" variant="text" color="secondary" size="small" @click="edit(row, true)" :disabled="!can(kind+'.delete')" /><VBtn icon="ri-delete-bin-line" :aria-label="$ui('Hapus promosi')" color="error" variant="text" size="small" :disabled="(saving) || !can(kind+'.delete')" @click="remove(row)" /></td></tr>
        </tbody></VTable>
        <VExpansionPanels v-if="rows.length" variant="accordion" class="d-md-none"><VExpansionPanel v-for="(row, rowIndex) in rows" :key="row.id" :value="row.id" elevation="0"><VExpansionPanelTitle><span class="row-number mr-3">{{ $number((page - 1) * pageSize + rowIndex + 1) }}.</span><span class="mr-3">{{ row.name }}</span><VChip :color="status(row) === 'Aktif' ? 'success' : 'secondary'" label size="small">{{$ui(status(row))}}</VChip></VExpansionPanelTitle><VExpansionPanelText><dl class="record-details"><dt v-if="row.code">{{$ui("Kode")}}</dt><dd v-if="row.code">{{ row.code }}</dd><dt>{{$ui("Potongan")}}</dt><dd>{{ amount(row) }}</dd><dt>{{$ui("Minimum belanja")}}</dt><dd>{{ saleMoney(Math.round(Number(row.min_purchase) * 100)) }}</dd><dt>{{$ui("Penggunaan")}}</dt><dd>{{ row.used_count }} / {{ row.max_uses ?? '∞' }}</dd><dt>{{$ui("Mulai")}}</dt><dd>{{ period(row.start_date) }}</dd><dt>{{$ui("Berakhir")}}</dt><dd>{{ period(row.end_date) }}</dd></dl><div class="dialog-actions mt-4"><VBtn variant="tonal" size="small" @click="edit(row)" :disabled="!can(kind+'.update')">{{$ui("Ubah promosi")}}</VBtn><VBtn variant="text" color="secondary" size="small" @click="edit(row, true)" :disabled="!can(kind+'.delete')">{{ row.archived ? $ui('Pulihkan promosi') : $ui('Arsipkan promosi') }}</VBtn><VBtn icon="ri-delete-bin-line" :aria-label="$ui('Hapus promosi')" color="error" variant="text" size="small" :disabled="(saving) || !can(kind+'.delete')" @click="remove(row)" /></div></VExpansionPanelText></VExpansionPanel></VExpansionPanels>
        <p v-if="!loading && !rows.length" class="list-empty" role="status">{{$ui("Belum ada")}} {{ title.toLowerCase() }} {{$ui("untuk pencarian ini.")}}</p>
        <ListPagination :page-size="pageSize" @update:page-size="pageSize = $event; load()" :model-value="page" @update:model-value="load" :length="last" :disabled="loading" />
    </VCard>
    <FormDialog v-model="open" :title="$ui(((archiving ? selected?.archived ? 'Pulihkan ' : 'Arsipkan ' : selected ? 'Ubah ' : 'Tambah ') + title.toLowerCase()))" :width="720" :busy="saving">
        <VAlert v-if="dialogError" type="error" variant="tonal" class="mb-6" role="alert">{{ dialogError }}</VAlert>
        <form v-if="archiving" @submit.prevent="save"><p class="mb-6">{{ selected?.name }} {{ selected?.archived ? $ui('akan tersedia kembali sesuai jadwal dan status aktifnya.') : $ui('akan disembunyikan dari POS. Riwayat pesanan tetap tersimpan.') }}</p><div class="dialog-actions"><VBtn type="submit" :loading="saving">{{ selected?.archived ? $ui('Pulihkan') : $ui('Arsipkan') }}</VBtn><VBtn variant="tonal" color="secondary" :disabled="saving" @click="open = false">{{$ui("Batal")}}</VBtn></div></form>
        <form v-else @submit.prevent="save"><VRow>
            <VCol v-if="kind === 'vouchers'" cols="12"><VSelect v-model="form.issuance_mode" :label="$ui('Penerbitan voucher')" :hint="$ui('Pilih Hadiah poin untuk menetapkan biaya penukaran.')" persistent-hint :items="$uiOptions([{ title: 'Voucher umum', value: 'public' }, { title: 'Hadiah poin', value: 'points' }])" :disabled="saving" /></VCol>
            <template v-if="kind === 'vouchers' && form.issuance_mode === 'points'"><VCol cols="12" sm="6"><NumberInput v-model="form.point_cost" :precision="0" :label="$ui('Biaya poin')" min="1" max="1000000000" required :disabled="saving" /></VCol><VCol cols="12" sm="6"><NumberInput v-model="form.valid_days" :precision="0" :label="$ui('Berlaku setelah ditukar (hari)')" min="1" max="3650" :required="!form.no_expiry" :disabled="saving || form.no_expiry" /><VCheckbox v-model="form.no_expiry" :label="$ui('Tanpa kedaluwarsa')" :disabled="saving" hide-details /></VCol></template>
            <VCol cols="12"><VTextField v-model="form.name" :label="$ui('Nama promosi')" required maxlength="150" :disabled="saving" autofocus /></VCol>
            <VCol v-if="kind === 'vouchers' && form.issuance_mode === 'public'" cols="12"><VTextField v-model="form.code" :label="$ui('Kode voucher')" required minlength="3" maxlength="50" :disabled="saving" :hint="$ui('Huruf, angka, tanda hubung, atau garis bawah; minimal 3 karakter.')" persistent-hint /></VCol>
            <VCol cols="12" sm="6"><VSelect v-model="form.type" :label="$ui('Jenis potongan')" :items="$uiOptions([{ title: 'Persentase', value: 'percentage' }, { title: 'Nominal', value: 'fixed' }, ...(kind === 'vouchers' ? [{ title: 'Produk gratis', value: 'free_product' }] : [])])" :disabled="saving" /></VCol>
            <VCol v-if="form.type !== 'free_product'" cols="12" sm="6"><NumberInput :precision="2" v-model="form.value" :label="$ui((form.type === 'percentage' ? 'Persentase' : 'Nominal potongan per unit'))" :suffix="form.type === 'percentage' ? '%' : undefined"  required :disabled="saving" /></VCol>
            <VCol cols="12" sm="6"><NumberInput :precision="2" v-model="form.min_purchase" :label="$ui('Minimum belanja produk sasaran')" prefix="Rp"  required :disabled="saving" /></VCol>
            <VCol v-if="form.type !== 'free_product'" cols="12" sm="6"><NumberInput :precision="2" v-model="form.max_discount" :label="$ui('Batas potongan per transaksi (opsional)')" prefix="Rp"  :disabled="saving" /></VCol>
            <VCol cols="12" sm="6"><VTextField v-model="form.start_date" type="datetime-local" :label="$ui('Mulai (opsional)')" :disabled="saving" /></VCol>
            <VCol cols="12" sm="6"><VTextField v-model="form.end_date" type="datetime-local" :label="$ui('Berakhir (opsional)')" :min="form.start_date || undefined" :disabled="saving" /></VCol>
            <VCol v-if="form.issuance_mode === 'public'" cols="12" sm="6"><NumberInput :precision="0" v-model="form.max_uses" :label="$ui('Kuota penggunaan (opsional)')"  min="1" max="1000000000" step="1" :disabled="saving" /></VCol>
            <VCol cols="12" sm="6"><TitleSwitch v-model="form.is_active" :title="$ui('Aktif')" :disabled="saving" /></VCol>
            
            <VCol cols="12"><VSelect v-model="form.product_scope" :label="$ui('Cakupan promosi')" :items="$uiOptions([{title:'Semua produk',value:'all'},{title:'Produk terpilih',value:'selected'}])"/></VCol><VCol v-if="form.product_scope === 'selected'" cols="12"><VAutocomplete v-model="form.product_ids" multiple chips closable-chips :items="$uiOptions(products)" item-title="name" item-value="id" :label="$ui('Pilih produk')" :disabled="saving" @update:search="productSearch = $event ?? ''" /></VCol>
            <VCol v-if="form.type === 'free_product'" cols="12"><GiftRulesEditor v-model="form.gift_rules" :products="products" :categories="categories" @search="productSearch=$event"/></VCol>
            <VCol cols="12" class="dialog-actions promotion-footer"><VBtn type="submit" :loading="saving">{{$ui("Simpan")}}</VBtn><VBtn variant="tonal" color="secondary" :disabled="saving" @click="open = false">{{$ui("Batal")}}</VBtn></VCol>
        </VRow></form>
    </FormDialog>
</template>

<style scoped>
.promotion-footer { position: sticky; bottom: -24px; background: rgb(var(--v-theme-surface)); z-index: 2; padding-block: 16px; border-top: 1px solid rgba(var(--v-theme-on-surface), .12); margin-top: 12px; }
</style>
