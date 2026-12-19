<script setup lang="ts">
import {useStoreAccess} from './useStoreAccess';
const {can}=useStoreAccess();
import { useLiveFilters } from './useLiveFilters';
import { confirmDelete, notify } from './alerts';
import ProductStockPanel from './ProductStockPanel.vue';
import FormDialog from './materialize/FormDialog.vue';
import ListPagination from './ListPagination.vue';
import { computed, ref, watch } from 'vue';
import { catalogRequest, type Classification, type Product } from './catalogApi';
import { useMerchantContext } from './merchantContext';
import { usePreferences } from './preferences';

const pageSize = ref(10);

const context = useMerchantContext();
const preferences = usePreferences();
const { t } = preferences;
const merchant = computed(() => context.context?.active_merchant_id);
const products = ref<Product[]>([]);
const categories = ref<Classification[]>([]);
const quota = ref<{ enabled: boolean; limit: number | null; used: number }>();
const filter = ref<number | null>(null);
const variantFilter = ref<number | null>(null);
const search = ref('');
const query = ref('');
const page = ref(1);
const stockOpen = ref(false), stockProduct = ref<Product>(), refresh = ref(0);
watch(stockOpen, (open, wasOpen) => { if (!open && wasOpen) refresh.value++; });
function inspectStock(product: Product) { stockProduct.value = product; stockOpen.value = true; }
const last = ref(1);
const busy = ref(false);
const error = ref('');
async function remove(product: Product) {
    if (!merchant.value || busy.value || !await confirmDelete('Hapus ' + product.name + ' dari katalog? Riwayat transaksi tetap disimpan.')) return;
    busy.value = true;
    try { const response = await catalogRequest(merchant.value, 'products/' + product.id, 'DELETE'); if (!response.ok) { const data = await response.json(); throw new Error(data.message || 'Produk gagal dihapus.'); }
        products.value = products.value.filter(item => item.id !== product.id); if (quota.value) quota.value.used--; await notify('success', 'Produk dihapus dari katalog.');
        const responseList = await catalogRequest(merchant.value, 'products?' + new URLSearchParams({ per_page: String(pageSize.value), page: String(page.value), q: query.value, ...(variantFilter.value !== null ? { has_variants: String(variantFilter.value) } : {}), ...(filter.value ? { category_id: String(filter.value) } : {}) })); if (responseList.ok) { const data = await responseList.json(); products.value = data.products; last.value = data.last_page; if (page.value > last.value) page.value = last.value; }
    } catch (e) { await notify('error', (e as Error).message); } finally { busy.value = false; }
}
const available = (product: Product) => product.effective_available && product.stock_units !== 0;
const availabilityLabel = (product: Product) => !product.effective_available ? t('Tidak tersedia', 'Unavailable') : product.stock_units === 0 ? t('Stok habis', 'Out of stock') : product.low_stock ? t('Stok menipis', 'Low stock') : t('Tersedia', 'Available');
const rootName = (id: number) => categories.value.find((category) => category.id === id)?.name ?? '';
const price = (value: string) => new Intl.NumberFormat(preferences.locale, { style: 'currency', currency: 'IDR', minimumFractionDigits: Number(value) % 1 === 0 ? 0 : 2, maximumFractionDigits: 2 }).format(Number(value));

watch([merchant, filter, query, page, pageSize, variantFilter, refresh], async ([active, category, term, current], _, cleanup) => {
    if (!active) return;
    let dropped = false;
    cleanup(() => { dropped = true; });
    busy.value = true;
    error.value = '';
    try {
        const params = new URLSearchParams({ per_page: String(pageSize.value), page: String(current) });
        if (variantFilter.value !== null) params.set('has_variants', String(variantFilter.value));
        if (category !== null) params.set('category_id', String(category));
        if (term.trim()) params.set('q', term.trim());
        const [records, classifications] = await Promise.all([
            catalogRequest(active, 'products?' + params),
            catalogRequest(active, 'categories'),
        ]);
        if (!records.ok) throw new Error();
        const [data, groups] = await Promise.all([records.json(), classifications.ok?classifications.json():Promise.resolve({categories:[]})]);
        if (dropped) return;
        products.value = data.products;
        quota.value = data.quota;
        last.value = data.last_page;
        categories.value = groups.categories;
    } catch {
        if (!dropped) {
            error.value = t('Daftar produk tidak dapat dimuat.', 'Could not load products.');
            products.value = [];
        }
    } finally {
        if (!dropped) busy.value = false;
    }
}, { immediate: true });
async function exportProducts(format: 'csv' | 'xlsx') {
    if (!merchant.value) return;
    try {
        const response = await catalogRequest(merchant.value, 'product-csv/export?format=' + format);
        if (!response.ok) throw new Error();
        const url = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = url;
        link.download = 'produk-kasiraja.' + format;
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch {
        error.value = t('Ekspor gagal.', 'Could not export products.');
    }
}

useLiveFilters([search], () => (() => { page.value = 1; query.value = String(search.value ?? '').trim(); })());
</script>

<template>
    <div class="page-heading">
        <h1 class="text-h5 font-weight-medium">{{ t('Daftar produk', 'Product list') }}</h1>
        <VChip v-if="quota" color="secondary" variant="tonal" size="small" label>{{ $number(quota.used) }} / {{ quota.limit ?? '–' }} {{ t('produk tenant', 'tenant products') }}</VChip>
    </div>
    <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
    <VCard :aria-busy="busy" data-tour="product-management">
        <VCardTitle>{{ t('Filter produk', 'Product filters') }}</VCardTitle>
        <VCardText class="d-flex flex-wrap ga-4">
            <VSelect v-model="filter" :label="t('Kategori atau subkategori', 'Category or subcategory')" clearable
                :items="$uiOptions(categories.map(category => ({ title: (category.parent_id ? rootName(category.parent_id) + ' / ' : '') + category.name, value: category.id })))"
                class="product-category-filter" @update:model-value="page = 1" />
            <VSelect v-model="variantFilter" :label="t('Varian produk', 'Product variants')" :items="$uiOptions([{ title: t('Dengan varian', 'With variants'), value: 1 }, { title: t('Tanpa varian', 'Without variants'), value: 0 }])" clearable class="product-category-filter" @update:model-value="page = 1" />
        </VCardText>
        <VDivider />
        <VCardText class="list-toolbar">
            <div class="d-flex flex-wrap ga-3">
                <VMenu v-if="quota">
                    <template #activator="{ props }"><VBtn v-bind="props" prepend-icon="ri-upload-2-line" append-icon="ri-arrow-down-s-line" color="secondary" variant="outlined" :disabled="!can('products.export')">{{ t('Ekspor', 'Export') }}</VBtn></template>
                    <VList><VListItem :title="$ui('CSV')" @click="exportProducts('csv')" /><VListItem :title="$ui('XLSX')" @click="exportProducts('xlsx')" /></VList>
                </VMenu>
                <VBtn v-if="quota?.enabled" to="/products/import" variant="tonal" color="secondary" prepend-icon="ri-download-2-line" :disabled="!can('products.import')" :aria-disabled="!can('products.import')">{{ t('Impor produk', 'Import products') }}</VBtn>
            </div>
            <div class="list-search">
                <form role="search" @submit.prevent="page = 1; query = search">
                    <VTextField v-model="search" :label="t('Cari produk', 'Find products')" prepend-inner-icon="ri-search-line" maxlength="150" clearable
                        @click:clear="search = ''; query = ''; page = 1" />
                </form>
                <VBtn v-if="quota?.enabled && quota.limit !== null && quota.used < quota.limit" to="/products/new" prepend-icon="ri-add-line" :disabled="!can('products.create')" :aria-disabled="!can('products.create')">{{ t('Tambah produk', 'Add product') }}</VBtn>
            </div>
        </VCardText>
        <VDivider />
        <VProgressLinear v-if="busy" indeterminate />
        <VTable class="d-none d-md-block">
            <thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th>
                <th scope="col">{{ t('Produk', 'Product') }}</th><th scope="col">{{$ui("SKU")}}</th><th scope="col">{{ t('Kategori', 'Category') }}</th>
                <th scope="col">{{ t('Harga jual', 'Sale price') }}</th><th scope="col">{{$ui("Status")}}</th><th scope="col" class="text-end">{{ t('Tindakan', 'Actions') }}</th>
            </tr></thead>
            <tbody><tr v-for="(product, rowIndex) in products" :key="product.id"><td class="row-number">{{ $number((page - 1) * pageSize + rowIndex + 1) }}</td>
                <td><div class="d-flex align-center ga-3 py-3">
                    <VAvatar rounded color="secondary" variant="tonal" size="40">
                        <VImg v-if="product.thumbnail_url" :src="product.thumbnail_url" alt="" cover /><VIcon v-else icon="ri-image-line" />
                    </VAvatar>
                    <div class="record-identity"><RouterLink :to="'/products/' + product.id + '/edit'" class="record-link font-weight-medium">{{$catalog(product.name)}}</RouterLink><VChip v-if="product.has_variants" size="x-small" variant="tonal" class="ml-2">{{ t('Varian', 'Variants') }}</VChip><div v-if="product.description" class="text-body-2 text-medium-emphasis text-truncate">{{$catalog(product.description)}}</div></div>
                </div></td>
                <td class="text-medium-emphasis">{{ product.sku }}</td>
                <td>{{$catalog(product.category_name)}}<span v-if="product.subcategory_name"> / {{$catalog(product.subcategory_name)}}</span><VChip v-if="product.classification_archived" color="secondary" size="x-small" class="ml-2" label>{{ t('Arsip', 'Archived') }}</VChip></td>
                <td class="text-no-wrap">{{ price(product.effective_selling_price) }}<div v-if="product.stock_units != null" class="text-body-2 text-medium-emphasis">{{$ui("Stok")}} {{ $number(product.stock_units / 10000) }}</div><div v-if="product.branch_selling_price !== null" class="text-body-2 text-medium-emphasis">{{ t('Harga toko', 'Branch price') }}</div></td>
                <td><VChip :color="!available(product) ? 'secondary' : product.low_stock ? 'warning' : 'success'" size="small" label>{{ availabilityLabel(product) }}</VChip></td>
                <td class="text-end"><VBtn :to="'/products/' + product.id + '/edit'" icon="ri-edit-box-line" variant="text" color="secondary" size="small" :aria-label="t('Ubah', 'Edit')" :disabled="!can('products.update')"  :aria-disabled="!can('products.update')" /><VBtn v-if="product.type !== 'recipe'" icon="ri-stack-line" variant="text" color="secondary" size="small" :aria-label="$ui(('Kelola stok ' + product.name))" :title="$ui('Stok produk')" :disabled="(busy) || !can('product_stock.view')" @click="inspectStock(product)" /><VBtn icon="ri-delete-bin-line" variant="text" color="error" size="small" :aria-label="t('Hapus produk', 'Delete product')" :disabled="(busy) || !can('products.delete')" @click="remove(product)" /></td>
            </tr></tbody>
        </VTable>
        <VExpansionPanels variant="accordion" class="d-md-none">
            <VExpansionPanel v-for="(product, rowIndex) in products" :key="product.id" elevation="0">
                <VExpansionPanelTitle><span class="row-number mr-3">{{ $number((page - 1) * pageSize + rowIndex + 1) }}.</span>
                    <div class="d-flex align-center ga-3">
                        <VAvatar color="secondary" variant="tonal" size="36" rounded><VImg v-if="product.thumbnail_url" :src="product.thumbnail_url" alt="" cover /><VIcon v-else icon="ri-image-line" /></VAvatar>
                        <div class="record-identity"><div class="font-weight-medium">{{$catalog(product.name)}}<VChip v-if="product.has_variants" size="x-small" variant="tonal" class="ml-2">{{ t('Varian', 'Variants') }}</VChip></div><div class="text-body-2 text-medium-emphasis mt-1">{{ price(product.effective_selling_price) }}</div></div>
                    </div>
                </VExpansionPanelTitle>
                <VExpansionPanelText>
                    <dl class="record-details"><dt>{{$ui("SKU")}}</dt><dd>{{ product.sku }}</dd><dt>{{$ui("Kategori")}}</dt><dd>{{$catalog(product.category_name)}}<span v-if="product.subcategory_name"> / {{$catalog(product.subcategory_name)}}</span></dd><dt>{{$ui("Status")}}</dt><dd><VChip :color="!available(product) ? 'secondary' : product.low_stock ? 'warning' : 'success'" size="small" label>{{ availabilityLabel(product) }}</VChip></dd></dl>
                    <VBtn :to="'/products/' + product.id + '/edit'" size="small" variant="tonal" class="mt-4" :disabled="!can('products.update')" :aria-disabled="!can('products.update')">{{ t('Ubah', 'Edit') }}</VBtn><VBtn v-if="product.type !== 'recipe'" icon="ri-stack-line" variant="text" color="secondary" size="small" class="mt-4" :aria-label="$ui(('Kelola stok ' + product.name))" :title="$ui('Stok produk')" :disabled="(busy) || !can('product_stock.view')" @click="inspectStock(product)" /><VBtn variant="text" color="error" size="small" class="mt-4" :disabled="(busy) || !can('products.delete')" @click="remove(product)">{{ t('Hapus produk', 'Delete product') }}</VBtn>
                </VExpansionPanelText>
            </VExpansionPanel>
        </VExpansionPanels>
        <div v-if="!products.length && !busy" class="list-empty" role="status"><VIcon icon="ri-box-3-line" size="36" color="secondary" /><p class="text-body-1 mt-3 mb-0">{{ t('Belum ada produk.', 'No products yet.') }}</p></div>
        <ListPagination :page-size="pageSize" @update:page-size="pageSize = $event; page = 1" v-model="page" :length="last" :disabled="busy" />
    </VCard>
    <FormDialog v-model="stockOpen" :title="$ui(('Stok · ' + (stockProduct?.name ?? '')))" :width="900"><ProductStockPanel v-if="stockOpen && stockProduct && merchant" :merchant="merchant" :product="stockProduct.id" embedded /></FormDialog>
</template>


