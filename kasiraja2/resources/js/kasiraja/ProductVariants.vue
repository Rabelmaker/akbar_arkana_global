<script setup lang="ts">
import { useArrayPagination } from './useArrayPagination';
import ListPagination from './ListPagination.vue';
import { onMounted, ref } from 'vue';
import { catalogRequest } from './catalogApi';
import { usePreferences } from './preferences';
import FormDialog from './materialize/FormDialog.vue';

interface Variant {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    selling_price: string | null;
    cost_price: string | null;
    effective_selling_price: string;
    is_active: boolean;
    effective_active: boolean;
}

const props = defineProps<{ merchant: number; product: number }>();
const preferences = usePreferences();
const { t } = preferences;
const items = ref<Variant[]>([]);
const dialogOpen = ref(false);
const id = ref<number>();
const busy = ref(false);
const loaded = ref(false);
const error = ref('');
const dialogError = ref('');
const empty = () => ({ name: '', sku: '', barcode: '', selling_price: '', cost_price: '', is_active: true });
const form = ref(empty());
const endpoint = 'products/' + props.product + '/variants';
const formatPrice = (amount: string) => new Intl.NumberFormat(preferences.locale === 'en' ? 'en-ID' : 'id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: Number(amount) % 1 === 0 ? 0 : 2, maximumFractionDigits: 2 }).format(Number(amount));

async function load() {
    busy.value = true;
    error.value = '';
    try {
        const response = await catalogRequest(props.merchant, endpoint);
        if (!response.ok) throw new Error();
        items.value = (await response.json()).variants;
        loaded.value = true;
    } catch {
        error.value = t('Daftar varian gagal dimuat.', 'Could not load variants.');
    } finally {
        busy.value = false;
    }
}

function edit(variant?: Variant) {
    id.value = variant?.id;
    form.value = variant ? {
        name: variant.name, sku: variant.sku, barcode: variant.barcode ?? '',
        selling_price: variant.selling_price ?? '', cost_price: variant.cost_price ?? '', is_active: variant.is_active,
    } : empty();
    dialogError.value = '';
    dialogOpen.value = true;
}

async function save() {
    if (busy.value) return;
    busy.value = true;
    dialogError.value = '';
    try {
        const response = await catalogRequest(props.merchant, endpoint + (id.value ? '/' + id.value : ''), id.value ? 'PUT' : 'POST', {
            ...form.value,
            barcode: form.value.barcode || null,
            selling_price: form.value.selling_price || null,
            cost_price: form.value.cost_price || null,
        });
        if (!response.ok) {
            const details = await response.json().catch(() => ({}));
            dialogError.value = details.code === 'product_catalog_inactive'
                ? t('Langganan tenant belum aktif.', 'The tenant subscription is inactive.')
                : details.message ?? t('Varian gagal disimpan.', 'Could not save the variant.');
            return;
        }
        dialogOpen.value = false;
        await load();
    } catch {
        dialogError.value = t('Koneksi gagal. Coba lagi.', 'Connection failed. Please try again.');
    } finally {
        busy.value = false;
    }
}

onMounted(() => void load());
const { listRows, listPage, listLast, listSize } = useArrayPagination(items);
</script>

<template>
    <VCard class="mt-6" :aria-busy="busy">
        <VCardText class="list-toolbar">
            <h2 class="text-h6">{{ t('Varian produk', 'Product variants') }}</h2>
            <VBtn v-if="loaded" variant="tonal" size="small" prepend-icon="ri-add-line" :disabled="busy" @click="edit()">{{ t('Tambah varian', 'Add variant') }}</VBtn>
        </VCardText>
        <VAlert v-if="error" type="error" variant="tonal" class="mx-6 mb-6" role="alert">{{ error }}</VAlert>
        <VDivider />
        <VProgressLinear v-if="busy" indeterminate />
        <VTable v-if="loaded" class="d-none d-md-block">
            <thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th><th scope="col">{{ t('Nama', 'Name') }}</th><th scope="col">{{$ui("SKU")}}</th><th scope="col">{{ t('Harga jual', 'Sale price') }}</th><th scope="col">{{$ui("Status")}}</th><th scope="col" class="text-end">{{ t('Tindakan', 'Actions') }}</th></tr></thead>
            <tbody><tr v-for="(variant, rowIndex) in listRows" :key="variant.id"><td class="row-number">{{ $number((listPage - 1) * listSize + rowIndex + 1) }}</td>
                <td class="font-weight-medium">{{$catalog(variant.name)}}</td><td>{{ variant.sku }}</td>
                <td>{{ formatPrice(variant.effective_selling_price) }}<div v-if="variant.selling_price === null" class="text-body-2 text-medium-emphasis">{{ t('Harga produk', 'Product price') }}</div></td>
                <td><VChip :color="variant.effective_active ? 'success' : 'secondary'" size="small" label>{{ variant.effective_active ? t('Aktif', 'Active') : t('Nonaktif', 'Inactive') }}</VChip></td>
                <td class="text-end"><VBtn icon="ri-edit-box-line" variant="text" color="secondary" size="small" :aria-label="t('Ubah varian', 'Edit variant')" :disabled="busy" @click="edit(variant)" /></td>
            </tr></tbody>
        </VTable>
        <VExpansionPanels variant="accordion" class="d-md-none">
            <VExpansionPanel v-for="(variant, rowIndex) in listRows" :key="variant.id" elevation="0">
                <VExpansionPanelTitle><span class="row-number mr-3">{{ $number((listPage - 1) * listSize + rowIndex + 1) }}.</span>{{$catalog(variant.name)}}</VExpansionPanelTitle>
                <VExpansionPanelText>
                    <dl class="record-details"><dt>{{$ui("SKU")}}</dt><dd>{{ variant.sku }}</dd><dt>{{$ui("Harga jual")}}</dt><dd>{{ formatPrice(variant.effective_selling_price) }}</dd><dt>{{$ui("Status")}}</dt><dd>{{ variant.effective_active ? $ui('Aktif') : $ui('Nonaktif') }}</dd></dl>
                    <VBtn variant="tonal" size="small" class="mt-4" :disabled="busy" @click="edit(variant)">{{ t('Ubah varian', 'Edit variant') }}</VBtn>
                </VExpansionPanelText>
            </VExpansionPanel>
        </VExpansionPanels>
        <ListPagination v-model:page-size="listSize" v-model="listPage" :length="listLast" :disabled="busy" />
        <p v-if="loaded && !items.length" class="list-empty" role="status">{{ t('Belum ada varian.', 'No variants yet.') }}</p>
    </VCard>
    <FormDialog v-model="dialogOpen" :title="id ? t('Ubah varian', 'Edit variant') : t('Tambah varian', 'Add variant')" :busy="busy" :width="640">
        <form @submit.prevent="save">
            <VAlert v-if="dialogError" type="error" variant="tonal" class="mb-6" role="alert">{{ dialogError }}</VAlert>
            <VRow>
                <VCol cols="12"><VTextField v-model="form.name" :label="t('Nama varian', 'Variant name')" maxlength="120" required /></VCol>
                <VCol cols="12" sm="6"><VTextField v-model="form.sku" :label="$ui('SKU')" maxlength="64" required /></VCol>
                <VCol cols="12" sm="6"><VTextField v-model="form.barcode" :label="t('Kode batang', 'Barcode')" maxlength="64" /></VCol>
                <VCol cols="12" sm="6"><NumberInput :precision="2" v-model="form.selling_price" :label="t('Harga jual varian', 'Variant sale price')"  prefix="Rp" min="0" max="9999999999.99" step="0.01" /></VCol>
                <VCol cols="12" sm="6"><NumberInput :precision="2" v-model="form.cost_price" :label="t('Harga pokok varian', 'Variant cost price')"  prefix="Rp" min="0" max="9999999999.99" step="0.01" /></VCol>
                <VCol cols="12"><p class="text-body-2 text-medium-emphasis mb-4">{{ t('Harga jual kosong mengikuti harga produk di toko ini. Harga pokok kosong mengikuti harga pokok produk.', 'An empty sale price uses the product price at this branch. An empty cost uses the product cost.') }}</p><TitleSwitch v-model="form.is_active" :title="t('Varian aktif', 'Active variant')" /></VCol>
                <VCol cols="12" class="dialog-actions"><VBtn type="submit" :loading="busy">{{ t('Simpan varian', 'Save variant') }}</VBtn><VBtn variant="tonal" color="secondary" :disabled="busy" @click="dialogOpen = false">{{ t('Batal', 'Cancel') }}</VBtn></VCol>
            </VRow>
        </form>
    </FormDialog>
</template>



