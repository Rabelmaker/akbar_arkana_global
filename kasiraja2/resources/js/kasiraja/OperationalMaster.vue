<script setup lang="ts">
import { apiFetch } from './http';

import {storeDateInput} from './formatting';
import PurchaseFields from './PurchaseFields.vue';
import IngredientReceipt from './IngredientReceipt.vue';
import {useStoreAccess} from './useStoreAccess';
const {can}=useStoreAccess();
import { useLiveFilters } from './useLiveFilters';
import { usePreferences } from './preferences';
const LoyaltyWallet = defineAsyncComponent(() => import('./LoyaltyWallet.vue'));
import { loyaltyRequest } from './loyaltyApi';
import { saleRequestKey } from './salesApi';
import ListPagination from './ListPagination.vue';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { useMerchantContext } from './merchantContext';
import { notify, confirmDelete } from './alerts';
import ActionIcon from './materialize/ActionIcon.vue';
import FormDialog from './materialize/FormDialog.vue';

const walletCustomer = ref<number>(), walletOpen = ref(false), trashed = ref(false), restoreOpen = ref(false), restoreReason = ref(''), restoreCustomer = ref<number>(), restoreKey = ref('');
async function restoreCustomerData() { if (!merchant.value || !restoreCustomer.value) return; saving.value = true; try { await loyaltyRequest(merchant.value, 'customers/' + restoreCustomer.value + '/restore', 'POST', { reason: restoreReason.value, request_id: restoreKey.value || (restoreKey.value = saleRequestKey()) }); restoreOpen.value = false; await load(); await notify('success', 'Pelanggan dipulihkan.'); } catch (e) { await notify('error', (e as Error).message); } finally { saving.value = false; } }
const pageSize = ref(10), stockSize = ref(10);

const props = defineProps<{ resource: string; title: string }>();
const tracksStock = computed(() => ['ingredients', 'packaging'].includes(props.resource));
const asset = ref(false);
const units = ref<{ code: string; name: string }[]>([]);
type Row = { id: number; archived_at: string | null; is_asset?: boolean; product_ids?: number[]; products?: Option[]; stock_units?: number; unit?: string; [key: string]: any };
type Option = { id: number; name: string; unit?: string };
type Field = { key: string; label: string; type?: string; optional?: boolean };
const fields = computed<Field[]>(() => {
    switch (props.resource) {
        case 'tables': return [{ key: 'name', label: 'Nama meja' }, { key: 'capacity', label: 'Kapasitas', type: 'number' }];
        case 'customers': return [{ key: 'name', label: 'Nama' }, { key: 'phone', label: 'Telepon', type: 'tel', optional: true }, { key: 'email', label: 'Email', type: 'email', optional: true }];
        case 'recipes': return [{ key: 'product_id', label: 'Produk' }, { key: 'inventory_item_id', label: 'Bahan atau kemasan' }, { key: 'quantity', label: 'Jumlah', type: 'number' }];
        default: return [{ key: 'name', label: 'Nama' }, { key: 'unit', label: props.resource==='ingredients'?'Satuan pemakaian':'Satuan' }, { key: 'minimum_stock', label: 'Stok minimal', type: 'quantity', optional: true }, ...(props.resource === 'packaging' ? [{ key: 'size', label: 'Ukuran / bentuk', optional: true }, { key: 'cost_price', label: 'Harga pokok kemasan', type: 'money', optional: true }, { key: 'selling_price', label: 'Harga jual kemasan', type: 'money' }] : [])];
    }
});
const listFields=computed(()=>props.resource==='ingredients'?[...fields.value.slice(0,2),{key:'cost_price',label:'Biaya rata-rata / satuan',type:'money',optional:true},...fields.value.slice(2)]:fields.value);
const context = useMerchantContext();
const merchant = computed(() => context.context?.active_merchant_id);
const base = computed(() => context.context?.active_merchant_id ? '/api/v1/operations/' + context.context.active_merchant_id + '/' : '');
const rows = ref<Row[]>([]);
const search = ref('');
const page = ref(1);
const lastPage = ref(1);
const error = ref('');
const loading = ref(false);
const saving = ref(false);
const archiveTarget = ref<Row>();
const archiveOpen = ref(false);
const editorOpen = ref(false);
const editing = ref<Row>();
const form = ref<Record<string, string>>({});
const initialPurchase=ref(false),purchase=ref<Record<string,any>>({quantity:'1',package_size:'1000',package_name:'',unit:'ml',total_cost:'',occurred_at:new Date().toISOString().slice(0,16),note:''});
watch(()=>form.value.unit,unit=>{if(props.resource==='ingredients'&&!editing.value&&unit){purchase.value.unit=unit;purchase.value.package_size=['g','ml'].includes(unit)?'1000':'1';}});
const options = ref<{ products: Option[]; inventory: Option[] }>({ products: [], inventory: [] });
const optionSearch = ref('');
const stockOpen = ref(false);
const stockItem = ref<Row>();
const stockError = ref('');
const stockPage = ref(1);
const stockLastPage = ref(1);
const stockLoading = ref(false);
type Movement = { id: number; delta_units: number; balance_units: number; unit: string; note: string; created_at: string };
const movements = ref<Movement[]>([]);
const adjustment = ref({ direction: 'in', quantity: '', note: '' });
let adjustmentId = '';
let previousAdjustment = '';
const formatStock = (units: number | string | null | undefined) => new Intl.NumberFormat(usePreferences().locale === 'en' ? 'en-ID' : 'id-ID', { maximumFractionDigits: 4 }).format(Number(units ?? 0) / 10000);

async function loadMovements(target = 1) {
    if (!stockItem.value || stockLoading.value) return;
    stockLoading.value = true;
    stockError.value = '';
    try {
        const data = await request('inventory/' + stockItem.value.id + '/movements?per_page=' + stockSize.value + '&page=' + target);
        movements.value = data.data;
        stockPage.value = data.current_page;
        stockLastPage.value = data.last_page;
    } catch (failure) {
        stockError.value = (failure as Error).message;
    } finally {
        stockLoading.value = false;
    }
}

function openStock(row: Row) {
    stockItem.value = row;
    movements.value = [];
    stockPage.value = stockLastPage.value = 1;
    adjustment.value = { direction: 'in', quantity: '', note: '' };
    previousAdjustment = '';
    stockOpen.value = true;
    void loadMovements();
}

async function saveAdjustment() {
    if (!stockItem.value || saving.value || stockLoading.value) return;
    saving.value = true;
    stockError.value = '';
    try {
        const payload = JSON.stringify(adjustment.value);
        if (payload !== previousAdjustment) {
            adjustmentId = Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
        }
        previousAdjustment = payload;
        const movement = await request('inventory/' + stockItem.value.id + '/movements', 'POST', {
            ...adjustment.value, quantity: adjustment.value.quantity.trim().replace(',', '.'), request_id: adjustmentId,
        });
        stockItem.value.stock_units = movement.balance_units;
        previousAdjustment = '';
        adjustment.value.quantity = '';
        adjustment.value.note = '';
        await Promise.all([loadMovements(), load(page.value)]);
    } catch (failure) {
        stockError.value = (failure as Error).message;
    } finally {
        saving.value = false;
    }
}

async function request(path: string, method = 'GET', body?: object) {
    const response = await apiFetch(base.value + path, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    const json = response.status === 204 ? null : await response.json();
    if (!response.ok) {
        const message = response.status === 422
            ? Object.values(json.errors ?? {}).flat().join(' ') || json.message || 'Periksa isian formulir.'
            : json.message || 'Permintaan gagal. Periksa akses Anda dan coba lagi.';
        throw new Error(message);
    }
    return json;
}

let loadVersion = 0;
async function load(target = 1) {
    const version = ++loadVersion;
    if (!base.value) {
        loading.value = false;
        return;
    }
    error.value = '';
    loading.value = true;
    try {
        const data = await request(props.resource + '?' + new URLSearchParams({ per_page: String(pageSize.value), search: search.value, trashed: trashed.value ? '1' : '0', page: String(target) }));
        if (version !== loadVersion) return;
        rows.value = data.data;
        page.value = data.current_page;
        lastPage.value = data.last_page;
    } catch (failure) {
        if (version === loadVersion) error.value = (failure as Error).message;
    } finally {
        if (version === loadVersion) loading.value = false;
    }
}
watch([base, () => props.resource], () => {
    editorOpen.value = false;
    stockOpen.value = false;
    archiveOpen.value = false;
    archiveTarget.value = undefined;
    rows.value = [];
    search.value = '';
    void load();
}, { immediate: true });

async function loadOptions() {
    const result = await request('recipe-options?' + new URLSearchParams({ per_page: String(pageSize.value), search: optionSearch.value }));
    options.value = result;
    units.value = result.units;
}
function choices(key: string): Option[] {
    const items = key === 'product_id' ? options.value.products : options.value.inventory;
    const selected = Number(form.value[key]);
    if (selected && !items.some((item) => item.id === selected)) {
        const label = key === 'product_id' ? editing.value?.product_name : editing.value?.inventory_name;
        return [{ id: selected, name: String(label ?? selected) }, ...items];
    }
    return items;
}
function display(row: Row, key: string) {
    if (key === 'product_id') return row.product_name;
    if (key === 'inventory_item_id') return row.inventory_name;
    if (key === 'minimum_stock') return formatStock(row.minimum_stock_units);
    if (key === 'selling_price' || key === 'cost_price') return row[key] == null ? '—' : 'Rp ' + new Intl.NumberFormat(usePreferences().locale === 'en' ? 'en-ID' : 'id-ID', { maximumFractionDigits: props.resource==='ingredients'?8:2 }).format(Number(row[key]));
    return key==='name'&&props.resource!=='customers'?usePreferences().catalogText(row[key]):(row[key]??'—');
}
const editorError = ref('');
async function findOptions() {
    try {
        await loadOptions();
        editorError.value = '';
    } catch (failure) {
        editorError.value = (failure as Error).message;
    }
}
async function open(row?: Row) {
    initialPurchase.value=false;purchase.value.occurred_at=storeDateInput(context.context?.merchants.find(m=>m.id===merchant.value)?.timezone);
    editing.value = row;
    editorError.value = '';
    optionSearch.value = '';
    form.value = Object.fromEntries(fields.value.map(({ key }) => [key, String(key === 'minimum_stock' ? Number(row?.minimum_stock_units ?? 0) / 10000 : row?.[key] ?? (key === 'selling_price' ? '0' : ''))]));
    asset.value = !!row?.is_asset;
    editorOpen.value = true;
    if (props.resource === 'customers') form.value.phone_change_reason = '';
    if (tracksStock.value || props.resource === 'recipes') await findOptions();
}
watch(()=>form.value.unit,unit=>{if(props.resource==='ingredients'&&!editing.value&&unit)purchase.value.unit=unit;});
async function save() {
    if (saving.value) return;
    saving.value = true;
    editorError.value = '';
    try {
        const record = editing.value;
        await request(record ? props.resource + '/' + record.id : props.resource, record ? 'PUT' : 'POST', { ...form.value, ...(tracksStock.value ? { minimum_stock: form.value.minimum_stock || '0' } : {}), ...(props.resource==='ingredients'&&!record&&initialPurchase.value?{opening_purchase:{...purchase.value,request_id:saleRequestKey()}}:{}), ...(props.resource==='packaging' ? { cost_price: form.value.cost_price || null } : {}), ...(props.resource === 'packaging' ? { is_asset: asset.value } : {}) });
        editorOpen.value = false;
        await load(record ? page.value : 1); await notify('success', 'Data berhasil disimpan.');
    } catch (failure) {
        editorError.value = (failure as Error).message;
    } finally {
        saving.value = false;
    }
}
async function remove(row: Row) {
    if (saving.value || !await confirmDelete('Hapus ' + row.name + '?')) return;
    saving.value = true;
    try { await request(props.resource + '/' + row.id, 'DELETE'); await load(page.value); await notify('success', 'Data berhasil dihapus.'); }
    catch (failure) { await notify('error', (failure as Error).message); }
    finally { saving.value = false; }
}
function confirmArchive(row: Row) {
    archiveTarget.value = row;
    archiveOpen.value = true;
}
async function archive() {
    const row = archiveTarget.value;
    if (!row || saving.value) return;
    saving.value = true;
    try {
        await request(props.resource + '/' + row.id + '/archive', 'PATCH', { archived: !row.archived_at });
        archiveOpen.value = false;
        await load(page.value);
    } catch (failure) {
        error.value = (failure as Error).message;
    } finally {
        saving.value = false;
    }
}

useLiveFilters([search], () => load());
watch(trashed, () => { rows.value = []; void load(); }, { flush: 'sync' });
</script>

<template>
    <h1 class="text-h5 font-weight-medium mb-6">{{$ui(title)}}</h1>
    <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
    <VCard :aria-busy="loading">
        <VCardText class="list-toolbar">
            <form class="list-search" role="search" @submit.prevent="load()">
                <VTextField v-model="search" :label="$ui('Cari data')" prepend-inner-icon="ri-search-line" clearable
                    @click:clear="search = ''; load()" />
                
            </form>
            <VBtn prepend-icon="ri-add-line" :disabled="(!base || saving) || !can(resource+'.create')" @click="open()">{{$ui("Tambah")}}</VBtn>
        </VCardText>
        <VDivider />
        <VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memuat data')" /><VCardText v-if="resource === 'customers'" class="pt-6"><VSelect v-model="trashed" :label="$ui('Data pelanggan')" :items="$uiOptions([{ title: 'Aktif', value: false }, { title: 'Dihapus', value: true }])" hide-details /></VCardText>
        <div v-if="!base || (!loading && !rows.length)" class="list-empty" role="status">
            <VIcon :icon="error ? 'ri-error-warning-line' : 'ri-inbox-2-line'" size="36" color="secondary" />
            <p class="text-body-1 mt-3 mb-0">{{ !base ? $ui('Pilih toko untuk melihat data.') : error ? $ui('Data belum dapat ditampilkan.') : $ui('Belum ada data.') }}</p>
        </div>
        <VTable v-if="rows.length" class="d-none d-md-block">
            <thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th>
                <th v-for="field in listFields" :key="field.key" scope="col">{{$ui(field.label)}}</th>
                <th v-if="resource === 'customers'" scope="col">{{$ui("Poin")}}</th><th v-if="tracksStock" scope="col">{{$ui("Stok")}}</th><th scope="col">{{$ui("Status")}}</th><th scope="col" class="text-end">{{$ui("Aksi")}}</th>
            </tr></thead>
            <tbody>
                <tr v-for="(row, rowIndex) in rows" :key="row.id"><td class="row-number">{{ $number((page - 1) * pageSize + rowIndex + 1) }}</td>
                    <td v-for="(field, index) in listFields" :key="field.key" :class="{ 'font-weight-medium': index === 0 }">{{ display(row, field.key) }}</td>
                    <td v-if="resource === 'customers'">{{ $number(Number(row.loyalty_balance ?? 0)) }}</td><td v-if="tracksStock" class="text-no-wrap">{{ row.is_asset ? $ui('Aset · tidak dikurangi') : formatStock(row.stock_units) }}<VChip v-if="!row.is_asset && Number(row.stock_units) <= Number(row.minimum_stock_units ?? 0)" :color="Number(row.stock_units) === 0 ? 'error' : 'warning'" variant="tonal" size="x-small" class="ml-2">{{ Number(row.stock_units) === 0 ? $ui('Habis') : $ui('Menipis') }}</VChip></td>
                    <td><VChip :color="row.archived_at ? 'secondary' : 'success'" size="small" label>{{ row.deleted_at ? $ui('Dihapus') : row.archived_at ? $ui('Diarsipkan') : $ui('Aktif') }}</VChip></td>
                    <td class="text-end text-no-wrap"><IngredientReceipt v-if="resource==='ingredients'&&merchant" :merchant="merchant" :item="row" @saved="load()"/><VBtn v-if="resource === 'customers' && !trashed" icon="ri-medal-line" v-tooltip="$ui('Detail poin pelanggan')" :aria-label="$ui('Detail poin pelanggan')" width="44" height="44" variant="text" @click="walletCustomer = row.id; walletOpen = true" :disabled="!can('loyalty.view')" /><VBtn v-if="resource === 'customers' && trashed" icon="ri-history-line" v-tooltip="$ui('Pulihkan pelanggan')" :aria-label="$ui('Pulihkan pelanggan')" width="44" height="44" variant="text" @click="restoreCustomer = row.id; restoreReason = ''; restoreKey = ''; restoreOpen = true" :disabled="!can('customers.restore')" />
                        <VBtn v-if="tracksStock && !row.is_asset" icon="ri-history-line" variant="text" color="secondary" size="small"
                            :aria-label="$ui('Mutasi stok')" :disabled="(saving || stockLoading) || !can('inventory.view')" @click="openStock(row)" />
                        <VBtn v-if="!trashed" icon="ri-edit-box-line" variant="text" color="secondary" width="44" height="44" v-tooltip="$ui('Ubah')" :aria-label="$ui('Ubah')" @click="open(row)" :disabled="!can(resource+'.update')" />
                        <VBtn v-if="(tracksStock || resource === 'customers') && !trashed" icon="ri-delete-bin-line" v-tooltip="$ui('Hapus')" :aria-label="$ui('Hapus')" color="error" variant="text" width="44" height="44" :disabled="(saving) || !can(resource+'.delete')" @click="remove(row)" />
                        <VBtn v-else-if="resource !== 'customers'" :icon="row.archived_at ? 'ri-inbox-unarchive-line' : 'ri-archive-line'" variant="text" color="secondary" size="small"
                            :aria-label="$ui((row.archived_at ? 'Pulihkan' : 'Arsipkan'))" :disabled="(saving) || !can(resource+'.delete')" @click="confirmArchive(row)" />
                    </td>
                </tr>
            </tbody>
        </VTable>
        <VExpansionPanels v-if="rows.length" :key="resource" variant="accordion" class="d-md-none">
            <VExpansionPanel v-for="(row, rowIndex) in rows" :key="row.id" :value="row.id" elevation="0">
                <VExpansionPanelTitle><span class="row-number mr-3">{{ $number((page - 1) * pageSize + rowIndex + 1) }}.</span>
                    <div class="d-flex flex-wrap align-center ga-3">
                        <span class="font-weight-medium">{{ display(row, fields[0].key) }}</span>
                        <VChip :color="row.archived_at ? 'secondary' : 'success'" size="small" label>{{ row.deleted_at ? $ui('Dihapus') : row.archived_at ? $ui('Diarsipkan') : $ui('Aktif') }}</VChip>
                    </div>
                </VExpansionPanelTitle>
                <VExpansionPanelText>
                    <dl class="record-details">
                        <template v-for="field in listFields.slice(1)" :key="field.key"><dt>{{$ui(field.label)}}</dt><dd>{{ display(row, field.key) }}</dd></template>
                        <template v-if="resource === 'customers'"><dt>{{$ui("Poin")}}</dt><dd>{{ $number(Number(row.loyalty_balance ?? 0)) }}</dd></template><template v-if="tracksStock"><dt>{{$ui("Stok")}}</dt><dd>{{ row.is_asset ? $ui('Aset · tidak dikurangi') : formatStock(row.stock_units) }}<VChip v-if="!row.is_asset && Number(row.stock_units) <= Number(row.minimum_stock_units ?? 0)" :color="Number(row.stock_units) === 0 ? 'error' : 'warning'" variant="tonal" size="x-small" class="ml-2">{{ Number(row.stock_units) === 0 ? $ui('Habis') : $ui('Menipis') }}</VChip></dd></template>
                    </dl>
                    <div class="d-flex flex-wrap ga-3 mt-4"><IngredientReceipt v-if="resource==='ingredients'&&merchant" :merchant="merchant" :item="row" text @saved="load()"/>
                        <ActionIcon v-if="resource === 'customers' && !trashed" @click="walletCustomer = row.id; walletOpen = true" :disabled="!can('loyalty.view')" icon="ri-wallet-3-line" :label="$ui('Detail poin pelanggan')"/><ActionIcon v-if="resource === 'customers' && trashed" @click="restoreCustomer = row.id; restoreReason = ''; restoreKey = ''; restoreOpen = true" :disabled="!can('customers.restore')" icon="ri-history-line" :label="$ui('Pulihkan pelanggan')"/><VBtn v-if="tracksStock && !row.is_asset" size="small" variant="tonal" color="secondary" :disabled="(saving || stockLoading) || !can('inventory.view')" @click="openStock(row)">{{$ui("Mutasi stok")}}</VBtn>
                        <ActionIcon v-if="!trashed" @click="open(row)" :disabled="!can(resource+'.update')" icon="ri-edit-box-line" :label="$ui('Ubah')"/>
                        <ActionIcon v-if="(tracksStock || resource === 'customers') && !trashed" :disabled="(saving) || !can(resource+'.delete')" @click="remove(row)" icon="ri-delete-bin-line" :label="$ui('Hapus')" color="error"/><VBtn v-else-if="resource !== 'customers'" size="small" variant="text" color="secondary" :disabled="(saving) || !can(resource+'.delete')" @click="confirmArchive(row)">{{ row.archived_at ? $ui('Pulihkan') : $ui('Arsipkan') }}</VBtn>
                    </div>
                </VExpansionPanelText>
            </VExpansionPanel>
        </VExpansionPanels>
        <ListPagination :page-size="pageSize" @update:page-size="pageSize = $event; load()" :model-value="page" @update:model-value="load" :length="lastPage" :disabled="loading" />
    </VCard>

    <FormDialog modern v-model="editorOpen" :title="$ui(((editing ? 'Ubah ' : 'Tambah ') + (resource === 'tables' ? 'meja' : title.toLowerCase())))" :busy="saving">
        <form @submit.prevent="save">
            <VAlert v-if="editorError" type="error" variant="tonal" class="mb-6" role="alert">{{ editorError }}</VAlert>
            <div v-if="resource === 'recipes'" class="d-flex ga-3 mb-6">
                <VTextField v-model="optionSearch" :label="$ui('Cari produk atau bahan')" prepend-inner-icon="ri-search-line" @keydown.enter.prevent="findOptions" />
                
            </div>
            <VRow><VCol v-if="resource === 'customers' && editing" cols="12"><VTextField v-model="form.phone_change_reason" :label="$ui('Catatan perubahan nomor HP')" maxlength="500" /></VCol>
                <VCol v-for="field in fields" :key="field.key" cols="12">
                    <VSelect v-if="field.key.endsWith('_id')" v-model="form[field.key]" :label="$ui((field.label))"
                        :items="$uiOptions(choices(field.key).map(option => ({ title: option.name + (option.unit ? ' · ' + option.unit : ''), value: String(option.id) })))"
                        required :disabled="saving" />
                    <VAutocomplete v-else-if="field.key === 'unit'" v-model="form.unit" :label="$ui(resource==='ingredients'?'Satuan pemakaian resep':'Satuan')" :hint="resource==='ingredients'?$ui('Contoh: ml untuk susu, g untuk tepung.'):undefined" persistent-hint :items="$uiOptions(units.map(unit => ({ title: unit.name + ' (' + unit.code + ')', value: unit.code })))" aria-required="true" :disabled="saving" /><VSelect v-else-if="field.key === 'size'" v-model="form.size" :label="$ui('Ukuran / bentuk')" :items="$uiOptions(['S', 'M', 'L', 'XL', 'Bowl', 'Box', 'Gelas', 'Lainnya'])" clearable :disabled="saving" /><NumberInput v-else-if="field.type === 'quantity'" v-model="form[field.key]" :precision="4" :label="$ui((field.label))" min="0" max="9999999999.9999" :disabled="saving || asset" /><NumberInput v-else-if="field.type === 'money'" v-model="form[field.key]" :label="$ui((field.label))" prefix="Rp" :required="!field.optional" :disabled="saving" /><NumberInput v-else-if="field.type === 'number'" v-model="form[field.key]" :precision="field.key === 'quantity' ? 4 : 0" :label="$ui((field.label))" :required="!field.optional" :disabled="saving" /><VTextField v-else v-model="form[field.key]" :label="$ui((field.label))" :type="field.type ?? 'text'"
                        :step="field.key === 'quantity' ? '0.0001' : undefined" :required="!field.optional" :disabled="saving" />
                </VCol>
                <template v-if="resource==='ingredients'&&!editing"><VCol cols="12"><VSwitch v-model="initialPurchase" :label="$ui('Catat pembelian awal')"/></VCol><VCol v-if="initialPurchase" cols="12"><PurchaseFields v-model="purchase" :base-unit="form.unit"/></VCol></template><template v-if="resource === 'packaging'"><VCol cols="12"><VSelect v-model="asset" :label="$ui('Jenis wadah')" :items="$uiOptions([{ title: 'Kemasan habis pakai (stok)', value: false }, { title: 'Aset / wadah pakai ulang', value: true }])" /></VCol></template>
                <VCol cols="12" class="dialog-actions">
                    <VBtn type="submit" :loading="saving">{{$ui("Simpan")}}</VBtn>
                    <VBtn variant="tonal" color="secondary" :disabled="saving" @click="editorOpen = false">{{$ui("Batal")}}</VBtn>
                </VCol>
            </VRow>
        </form>
    </FormDialog>

    <FormDialog modern v-model="walletOpen" :title="$ui('Pelanggan dan poin')" :width="920"><LoyaltyWallet v-if="walletOpen && walletCustomer && merchant" :merchant="merchant" :customer="walletCustomer" @loaded="wallet => { const row = rows.find(row => row.id === wallet.customer.id); if (row) row.loyalty_balance = wallet.balance; }" /></FormDialog>
    <FormDialog modern v-model="restoreOpen" :title="$ui('Pulihkan pelanggan')" :width="560" :busy="saving"><form @submit.prevent="restoreCustomerData"><VTextarea v-model="restoreReason" :label="$ui('Catatan pemulihan')" required maxlength="500" /><VBtn type="submit" class="mt-4" :loading="saving">{{$ui("Pulihkan")}}</VBtn></form></FormDialog>
    <FormDialog modern v-model="archiveOpen" :title="$ui((archiveTarget?.archived_at ? 'Pulihkan data' : 'Arsipkan data'))" :busy="saving" :width="460">
        <p class="text-body-1 mb-6">{{ archiveTarget?.name ?? archiveTarget?.product_name }}</p>
        <div class="dialog-actions">
            <VBtn :loading="saving" @click="archive">{{ archiveTarget?.archived_at ? $ui('Pulihkan') : $ui('Arsipkan') }}</VBtn>
            <VBtn variant="tonal" color="secondary" :disabled="saving" @click="archiveOpen = false">{{$ui("Batal")}}</VBtn>
        </div>
    </FormDialog>

    <FormDialog modern v-if="tracksStock" v-model="stockOpen" :title="$ui('Mutasi stok')" :busy="saving" :width="680">
        <div class="d-flex align-center justify-space-between ga-4 mb-6">
            <div><h3 class="text-body-1 font-weight-medium">{{ stockItem?.name }}</h3><span class="text-body-2 text-medium-emphasis">{{$ui("Stok persediaan")}}</span></div>
            <VChip color="primary" label>{{ formatStock(stockItem?.stock_units) }} {{ stockItem?.unit }}</VChip>
        </div>
        <VAlert v-if="stockError" type="error" variant="tonal" class="mb-6" role="alert">{{ stockError }}</VAlert>
        <form v-if="stockItem && !stockItem.archived_at" class="mb-6" @submit.prevent="saveAdjustment">
            <VRow>
                <VCol cols="12" sm="6"><VSelect v-model="adjustment.direction" :label="$ui('Jenis mutasi')" :items="$uiOptions([{ title: 'Stok masuk', value: 'in' }, { title: 'Stok keluar', value: 'out' }])" :disabled="saving" /></VCol>
                <VCol cols="12" sm="6"><NumberInput :precision="4" v-model="adjustment.quantity" :label="$ui('Jumlah')"  maxlength="15" required :disabled="saving" /></VCol>
                <VCol cols="12"><VTextarea v-model="adjustment.note" :label="$ui('Catatan')" rows="2" maxlength="255" required :disabled="saving" /></VCol>
                <VCol cols="12"><VBtn type="submit" :loading="saving" :disabled="stockLoading">{{$ui("Catat mutasi")}}</VBtn></VCol>
            </VRow>
        </form>
        <VDivider class="mb-6" />
        <h3 class="text-subtitle-1 mb-4">{{$ui("Riwayat mutasi")}}</h3>
        <VProgressLinear v-if="stockLoading" indeterminate />
        <p v-else-if="!movements.length" class="text-body-2 text-medium-emphasis">{{$ui("Belum ada mutasi.")}}</p>
        <VList v-else class="pa-0" lines="three">
            <VListItem v-for="movement in movements" :key="movement.id" class="px-0">
                <template #prepend><VAvatar :color="movement.delta_units > 0 ? 'success' : 'error'" variant="tonal" size="36" class="mr-3"><VIcon :icon="movement.delta_units > 0 ? 'ri-arrow-left-down-line' : 'ri-arrow-right-up-line'" size="20" /></VAvatar></template>
                <VListItemTitle>{{ movement.delta_units > 0 ? '+' : '' }}{{ formatStock(movement.delta_units) }} {{ movement.unit }}</VListItemTitle>
                <VListItemSubtitle>{{ movement.note }}</VListItemSubtitle>
                <VListItemSubtitle>{{ movement.created_at }} {{$ui("· Stok")}} {{ formatStock(movement.balance_units) }}</VListItemSubtitle>
            </VListItem>
        </VList>
        <ListPagination :page-size="stockSize" @update:page-size="stockSize = $event; loadMovements(1)" :model-value="stockPage" :length="stockLastPage" :disabled="stockLoading || saving" @update:model-value="loadMovements($event)" />
    </FormDialog>
</template>


