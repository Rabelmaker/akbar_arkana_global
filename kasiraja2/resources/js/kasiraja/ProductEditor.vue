<script setup lang="ts">
import { apiFetch } from './http';

import { useLiveFilters } from './useLiveFilters';
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FileDropzone from './FileDropzone.vue';
import PackagingPriceFields from './PackagingPriceFields.vue';
import { emptyConfiguration, type ProductConfiguration, type InventoryChoice, type VariantDraft } from './productConfiguration';
import { notify } from './alerts';
import ProductPhoto from './ProductPhoto.vue';
import { catalogRequest, type Classification, type Product, type AddonGroup } from './catalogApi';
import { useMerchantContext } from './merchantContext';
import { usePreferences } from './preferences';

const context = useMerchantContext();
const preferences = usePreferences();
const { t } = preferences;
const route = useRoute();
const router = useRouter();
const editing = computed(() => route.params.product ? Number(route.params.product) : null);
const merchant = computed(() => context.context?.active_merchant_id);
const classifications = ref<Classification[]>([]);
const current = ref<Product>();
const sharedPacking = ref(false);
const tab = ref(0), detailsOpen = ref(false), editorForm = ref<HTMLFormElement>();
const expandedVariants = ref<number[]>([]);
const configuration = ref<ProductConfiguration>(emptyConfiguration()), inventory = ref<InventoryChoice[]>([]), groups = ref<AddonGroup[]>([]), inventorySearch = ref(''), photos = ref<File[]>([]), savedId = ref<number>();
async function loadInventory() {
    if (!merchant.value) return;
    const params = new URLSearchParams({ q: inventorySearch.value });
    for (const id of [...configuration.value.packaging, ...configuration.value.variants.flatMap(item => item.packaging)].map(item => item.inventory_item_id).filter(Boolean)) params.append('ids[]', String(id));
    const response = await catalogRequest(merchant.value, 'inventory-options?' + params); if (!response.ok) throw new Error('Pilihan alat dan kemasan gagal dimuat.');
    inventory.value = (await response.json()).inventory;
}
async function findInventory() { try { await loadInventory(); } catch (e) { await notify('error', (e as Error).message); } }
function addVariant() { expandedVariants.value = [configuration.value.variants.length]; configuration.value.variants.push({ photo_file: [], name: '', sku: '', barcode: '', selling_price: '', cost_price: '', opening_stock: '0', minimum_stock: '0', is_active: true, custom_configuration: false, packaging: [] }); }
function variantPrice(variant: VariantDraft) { const value = Number(variant.custom_configuration && variant.selling_price !== '' && variant.selling_price !== null ? variant.selling_price : form.value.selling_price); return new Intl.NumberFormat(preferences.locale === 'en' ? 'en-ID' : 'id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: value % 1 ? 2 : 0, maximumFractionDigits: 2 }).format(value); }
function cleanConfiguration(): ProductConfiguration {
    const packing = (rows: ProductConfiguration['packaging']) => rows.map(row => ({ fulfillment:row.fulfillment, inventory_item_id: row.inventory_item_id, quantity: String(row.quantity).replace(',', '.'), use_master_price: true, price_included: row.price_included !== false }));
    return { packaging: packing(configuration.value.packaging), group_ids: configuration.value.group_ids, variants: configuration.value.variants.map(({photo_file,photo_url,remove_photo,...item}) => ({ ...item, sku: item.sku.toUpperCase(), barcode: item.barcode || null, selling_price: item.selling_price || null, cost_price: item.cost_price || null, opening_stock: item.opening_stock || '0', minimum_stock: item.minimum_stock || '0', packaging: packing(item.packaging) })) };
}
const form = ref({
    name: '', sku: '', barcode: '', description: '', selling_price: '', cost_price: '',
    category_id: null as number | null, subcategory_id: null as number | null, type: 'retail', custom_tags: [] as string[], is_featured: false, is_specialty: false, is_active: true, has_variants: false, opening_stock: '0', minimum_stock: '0',
});
const busy = ref(false);
const loaded = ref(false);
const error = ref('');
const roots = computed(() => classifications.value.filter((item) => item.parent_id === null));
const children = computed(() => classifications.value.filter((item) => item.parent_id !== null && item.parent_id === form.value.category_id));
const showOldRoot = computed(() => current.value && !roots.value.some((item) => item.id === current.value?.category_id));
const showOldChild = computed(() => current.value?.subcategory_id && form.value.category_id === current.value.category_id
    && !children.value.some((item) => item.id === current.value?.subcategory_id));
const nameOf = (item: Classification) => preferences.locale === 'en' ? item.name_en || item.name : item.name;
const types = [
    ['retail', 'Ritel', 'Retail'], ['recipe', 'Berbasis resep', 'Recipe based'],
    ['service', 'Jasa', 'Service'], ['bundle', 'Bundel', 'Bundle'],
];

watch([merchant, editing], async ([active, id], _, onCleanup) => {
    if (!active) return;
    let dropped = false;
    onCleanup(() => { dropped = true; });
    loaded.value = false; tab.value = 0; sharedPacking.value = false; detailsOpen.value = false; expandedVariants.value = []; savedId.value = undefined; photos.value = []; configuration.value = emptyConfiguration(); inventorySearch.value = '';
    error.value = '';
    try {
        const [categories, product, addons] = await Promise.all([
            catalogRequest(active, 'categories'),
            id === null ? Promise.resolve(undefined) : catalogRequest(active, 'products/' + id),
            catalogRequest(active, 'addon-groups'),
        ]);
        if (!categories.ok || !addons.ok || (product && !product.ok)) throw new Error();
        const data = await categories.json();
        const record: Product | undefined = product && await product.json();
        if (dropped) return;
        classifications.value = data.categories;
        current.value = record;
        configuration.value = (record as (Product & { configuration: ProductConfiguration }) | undefined)?.configuration ?? emptyConfiguration();
        groups.value = (await addons.json()).groups;
        await loadInventory();
        form.value = record ? {
            name: record.name, sku: record.sku, barcode: record.barcode ?? '', description: record.description ?? '',
            selling_price: record.selling_price, cost_price: record.cost_price ?? '',
            category_id: record.category_id, subcategory_id: record.subcategory_id, type: record.type, custom_tags: record.custom_tags??[], is_featured: !!record.is_featured, is_specialty: !!record.is_specialty, is_active: record.is_active, has_variants: !!record.has_variants, opening_stock: '0', minimum_stock: '0',
        } : {
            name: '', sku: '', barcode: '', description: '', selling_price: '', cost_price: '',
            category_id: null, subcategory_id: null, type: 'retail', custom_tags: [] as string[], is_featured: false, is_specialty: false, is_active: true, has_variants: false, opening_stock: '0', minimum_stock: '0',
        };
        loaded.value = true;
    } catch {
        if (!dropped) error.value = t('Formulir produk tidak dapat dimuat.', 'Could not load the product form.');
    }
}, { immediate: true });

async function save() {
    if (!merchant.value || !loaded.value || busy.value) return;
    const invalid = editorForm.value?.querySelector<HTMLInputElement>('input:invalid, textarea:invalid');
    if (invalid) { tab.value = Number(invalid.closest('[data-editor-tab]')?.getAttribute('data-editor-tab') ?? 0); detailsOpen.value = true; const variant = invalid.closest('[data-variant-index]'); if (variant) expandedVariants.value = [Number(variant.getAttribute('data-variant-index'))]; await nextTick(); invalid.focus(); invalid.reportValidity(); return; }
    busy.value = true;
    error.value = '';
    try {
        const response = await catalogRequest(
            merchant.value, !(editing.value ?? savedId.value) ? 'products' : 'products/' + (editing.value ?? savedId.value),
            !(editing.value ?? savedId.value) ? 'POST' : 'PUT',
            { ...form.value, configuration: { ...cleanConfiguration(), variants: form.value.has_variants ? cleanConfiguration().variants : undefined }, barcode: form.value.barcode || null, cost_price: form.value.cost_price === '' ? null : form.value.cost_price },
        );
        if (!response.ok) {
            const detail = await response.json().catch(() => ({}));
            error.value = Object.values(detail.errors ?? {}).flat().join(' ') || (detail.code === 'tenant_product_quota_reached'
                ? t('Kuota produk tenant sudah penuh.', 'The tenant product quota has been reached.')
                : detail.code === 'product_catalog_inactive'
                    ? t('Langganan tenant belum aktif.', 'The tenant subscription is inactive.')
                    : detail.message ?? t('Produk gagal disimpan.', 'Could not save the product.'));
            const keys = Object.keys(detail.errors ?? {}); tab.value = keys.some(key => key.includes('group_ids')) ? 1 : 0; detailsOpen.value = true; const key = keys.find(key => /variants\.\d+/.test(key)); if (key) expandedVariants.value = [Number(key.match(/variants\.(\d+)/)?.[1] ?? 0)];
            await notify('error', error.value);
            return;
        }
        const media = configuration.value.variants.map(v=>({photo_file:v.photo_file??[],remove_photo:v.remove_photo??false}));
        const record = await response.json(); savedId.value = record.id; current.value = record; configuration.value = record.configuration; configuration.value.variants.forEach((v,i)=>Object.assign(v,media[i]??{photo_file:[]}));
        const saved = record;
        for(const [index,variant] of configuration.value.variants.entries()){
            const id = variant.id ?? saved.configuration?.variants?.[index]?.id;
            if(!id || (!variant.photo_file?.length && !variant.remove_photo))continue;
            const body=new FormData();if(variant.photo_file?.[0])body.append('photo',variant.photo_file[0]);
            const r=await apiFetch('/api/v1/catalog/'+merchant.value+'/products/'+record.id+'/variants/'+id+'/photo',{method:variant.photo_file?.length?'POST':'DELETE',headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content??''},body:variant.photo_file?.length?body:undefined});
            if(!r.ok)throw new Error('Produk tersimpan, tetapi foto varian belum berhasil disimpan. Coba kembali.');
            variant.id=id;variant.photo_url=(await r.json()).photo_url;variant.photo_file=[];variant.remove_photo=false;
        }
        while (photos.value.length) {
            const body = new FormData(); body.append('photo', photos.value[0]);
            const upload = await apiFetch('/api/v1/catalog/' + merchant.value + '/products/' + record.id + '/photos', { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' }, body });
            if (!upload.ok) { const detail = await upload.json().catch(() => ({})); error.value = t('Produk tersimpan. Foto belum tersimpan: ', 'Product saved. Photo not saved: ') + (Object.values(detail.errors ?? {}).flat().join(' ') || detail.message || 'Coba unggah kembali.'); await notify('error', error.value); return; }
            photos.value = photos.value.slice(1);
        }
        await notify('success', t('Produk beserta varian, alat/kemasan dan add-on berhasil disimpan.', 'Product, variants, packaging and add-ons saved.'));
        await router.push('/products');
    } catch (failure) {
        error.value = failure instanceof Error ? failure.message : t('Koneksi gagal. Coba lagi.', 'Connection failed. Please try again.');
        await notify('error', error.value);
    } finally {
        busy.value = false;
    }
}

useLiveFilters([inventorySearch], () => findInventory());
</script>

<template>
    <div v-if="loaded" class="product-editor">
        <div class="page-heading"><h1 class="text-h5 font-weight-medium">{{ editing ? t('Ubah produk', 'Edit product') : t('Tambah produk', 'Add product') }}</h1><VBtn to="/products" variant="text" color="secondary">{{ t('Kembali ke produk', 'Back to products') }}</VBtn></div>
        <VCard class="mb-6"><VTabs v-model="tab" grow><VTab :value="0">{{ t('Informasi & Harga', 'Information & Pricing') }}</VTab><VTab :value="1">{{$ui("Add-on")}}</VTab></VTabs></VCard>
        <form id="product-editor-form" ref="editorForm" novalidate @submit.prevent="save">
            <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
            <div v-show="tab === 0" data-editor-tab="0">
        <VRow v-if="roots.length || current">
            <VCol cols="12" lg="8">
                <VCard>
                    <VCardTitle><TitleSwitch v-model="form.is_active" :title="t('Informasi produk', 'Product information')" :aria-label="t('Produk aktif', 'Active product')" :disabled="busy" heading /></VCardTitle>
                    <VCardText><VRow>
                        <VCol cols="12"><VTextField v-model="form.name" :label="t('Nama produk', 'Product name')" maxlength="150" required /></VCol>
                        <VCol cols="12"><VTextarea v-model="form.description" :label="t('Deskripsi (opsional)', 'Description (optional)')" rows="5" maxlength="5000" /></VCol>
                        <VCol cols="12" md="4"><VSelect v-model="form.type" :items="$uiOptions(types.map(([value, id, en]) => ({ value, title: t(id, en) })))" :label="t('Jenis produk', 'Product type')" /></VCol><VCol v-if="!editing && !savedId && form.type !== 'recipe' && !form.has_variants" cols="12" md="4"><NumberInput v-model="form.opening_stock" :precision="0" :label="$ui('Stok awal')" min="0" max="9999999999" /></VCol><VCol v-if="!editing && !savedId && form.type !== 'recipe' && !form.has_variants" cols="12" md="4"><NumberInput v-model="form.minimum_stock" :precision="0" :label="$ui('Stok minimal')" min="0" max="9999999999" /></VCol>

                    </VRow><VExpansionPanels v-model="detailsOpen" class="mt-5"><VExpansionPanel :value="true"><VExpansionPanelTitle>{{ t('Detail tambahan', 'Additional details') }}</VExpansionPanelTitle><VExpansionPanelText><VRow>                        <VCol cols="12" sm="6"><VTextField v-model="form.sku" :label="$ui('SKU')" maxlength="64" required /></VCol>
                        <VCol cols="12" sm="6"><VTextField v-model="form.barcode" :label="t('Kode batang', 'Barcode')" maxlength="64" /></VCol>
</VRow></VExpansionPanelText></VExpansionPanel></VExpansionPanels></VCardText>
                </VCard>
            </VCol>
            <VCol cols="12" lg="4">

                <VCard>
                    <VCardTitle>{{ t('Pengelompokan', 'Organization') }}</VCardTitle>
                    <VCardText><VRow>
                        <VCol cols="12">
                            <VSelect v-model="form.category_id" :label="t('Kategori utama', 'Parent category')" required
                                :items="$uiOptions([...(showOldRoot && current ? [{ value: current.category_id, title: current.category_name + ' · ' + t('Diarsipkan', 'Archived') }] : []), ...roots.map(item => ({ value: item.id, title: nameOf(item) }))])"
                                @update:model-value="form.subcategory_id = null" />
                        </VCol>
                        <VCol cols="12">
                            <VSelect v-model="form.subcategory_id" :label="t('Subkategori', 'Subcategory')" :disabled="!form.category_id" clearable
                                :items="$uiOptions([...(showOldChild && current ? [{ value: current.subcategory_id, title: current.subcategory_name + ' · ' + t('Diarsipkan', 'Archived') }] : []), ...children.map(item => ({ value: item.id, title: nameOf(item) }))])" />
                        </VCol>
                    <VCol cols="12"><p class="text-subtitle-2 mb-2">{{$ui("Tag produk")}}</p><VCheckbox v-model="form.is_featured" :label="$ui('Unggulan')" hide-details /><VCheckbox v-model="form.is_specialty" :label="$ui('Specialty')" hide-details /><VCombobox v-model="form.custom_tags" class="mt-4" :label="$ui('Tag buatan sendiri')" multiple chips closable-chips :items="$uiOptions([])" :hint="$ui('Ketik tag lalu tekan Enter. Maksimal 12 tag.')" persistent-hint/><p class="text-caption text-medium-emphasis mt-2">{{$ui("Top Selling muncul otomatis dari transaksi lunas 30 hari terakhir.")}}</p></VCol></VRow></VCardText>
                </VCard>
                <VCard class="mt-6 product-price-card">
                    <VCardTitle>{{ t('Harga', 'Pricing') }}</VCardTitle>
                    <VCardText><VRow>
                        <VCol cols="12"><NumberInput :precision="2" v-model="form.selling_price" :label="t('Harga jual', 'Sale price')" prefix="Rp"  min="0" max="9999999999.99" step="0.01" required /></VCol>
                        <VCol v-if="form.type!=='recipe'" cols="12"><NumberInput :precision="2" v-model="form.cost_price" :label="t('Harga pokok', 'Cost price')" prefix="Rp"  min="0" max="9999999999.99" step="0.01" /></VCol>
                        
                    </VRow></VCardText>
                </VCard>
            </VCol>
        </VRow>
        <VCard v-if="!editing" class="mt-6"><VCardTitle>{{ t('Foto produk', 'Product photos') }}</VCardTitle><VCardText><FileDropzone v-model="photos" :label="t('Foto produk', 'Product photos')" accept="image/jpeg,image/png,image/webp" multiple :max-files="8" :disabled="busy" /><p class="text-caption text-medium-emphasis mt-3">{{$ui("JPG, PNG, WebP · maksimal 3200 × 3200 px. Foto pertama menjadi foto utama.")}}</p></VCardText></VCard>
            </div>
            <div v-show="tab === 0" data-editor-tab="0" class="mt-6">
        <VAlert v-if="form.type==='recipe'" type="info" variant="tonal" class="mt-6">{{$ui("HPP bahan per porsi:")}} {{configuration.recipe_cost_minor==null?$ui('Belum lengkap'):$ui('Rp ')+$number(configuration.recipe_cost_minor/100)}}{{$ui(". HPP transaksi menambahkan biaya pilihan tambahan dan kemasan habis pakai. Atur komponen dan lihat HPP bahan pada menu Resep.")}}</VAlert><VCard v-if="true" class="mt-6"><VCardTitle>{{ t('Kemasan otomatis', 'Packaging') }}</VCardTitle><VCardText><div class="d-flex ga-3 mb-5"><VTextField v-model="inventorySearch" :label="t('Cari kemasan', 'Find packaging')" hide-details @keydown.enter.prevent="findInventory" /></div><PackagingPriceFields v-model="configuration.packaging" :inventory="inventory" :disabled="busy" /></VCardText></VCard>
        <VBtn v-if="false" type="button" variant="text" prepend-icon="ri-box-3-line" @click="sharedPacking = true">{{ t('Atur kemasan default bersama', 'Set shared default packaging') }}</VBtn>
        <VCard class="mt-6"><VCardText><TitleSwitch v-model="form.has_variants" :title="t('Varian produk', 'Product variants')" :aria-label="t('Gunakan varian', 'Use variants')" :disabled="busy" heading /><div v-if="form.has_variants" class="d-flex justify-end mt-3"><VBtn type="button" variant="tonal" size="small" prepend-icon="ri-add-line" :disabled="busy || configuration.variants.length >= 100" @click="addVariant">{{ t('Tambah varian', 'Add variant') }}</VBtn></div></VCardText><template v-if="form.has_variants"><VDivider /><VCardText>
            <p v-if="!configuration.variants.length" class="text-body-2 text-medium-emphasis">{{ t('Belum ada varian.', 'No variants yet.') }}</p>
            <VExpansionPanels v-model="expandedVariants" multiple variant="accordion" class="variant-panels"><VExpansionPanel v-for="(variant, index) in configuration.variants" :value="index" :data-variant-index="index" :key="variant.id ?? 'new-' + index"><VExpansionPanelTitle><div class="variant-summary"><strong>{{ variant.name || t('Varian baru', 'New variant') }}</strong><span class="text-body-2 text-medium-emphasis">{{ variant.sku || 'SKU' }} · {{ variantPrice(variant) }} · {{ $number(variant.custom_configuration ? variant.packaging.length : configuration.packaging.length) }} {{ t('pilihan kemasan', 'packaging choices') }}</span><span class="variant-badges"><VChip size="x-small" :color="variant.is_active ? 'success' : 'secondary'" variant="tonal">{{ variant.is_active ? t('Aktif', 'Active') : t('Nonaktif', 'Inactive') }}</VChip><VChip size="x-small" variant="tonal" color="secondary">{{ variant.custom_configuration ? t('Pengaturan khusus', 'Custom settings') : t('Mengikuti produk', 'Inherits product') }}</VChip></span></div></VExpansionPanelTitle><VExpansionPanelText><div class="variant-identity"><TitleSwitch v-model="variant.is_active" :title="t('Identitas varian', 'Variant identity')" :aria-label="t('Varian aktif', 'Active variant')" :disabled="busy" class="mb-4" /><VRow>
                <VCol cols="12" md="6"><VTextField v-model="variant.name" :label="t('Nama varian', 'Variant name')" required maxlength="120" :disabled="busy" /></VCol><VCol cols="12" sm="6" md="3"><VTextField v-model="variant.sku" :label="$ui('SKU varian')" required maxlength="64" :disabled="busy" /></VCol><VCol cols="12" sm="6" md="3"><VTextField v-model="variant.barcode" :label="t('Kode batang varian', 'Variant barcode')" maxlength="64" :disabled="busy" /></VCol><VCol v-if="!variant.id && form.type !== 'recipe'" cols="12" sm="6"><NumberInput v-model="variant.opening_stock" :precision="0" :label="$ui('Stok awal varian')" min="0" max="9999999999" :disabled="busy" /></VCol><VCol v-if="!variant.id && form.type !== 'recipe'" cols="12" sm="6"><NumberInput v-model="variant.minimum_stock" :precision="0" :label="$ui('Stok minimal varian')" min="0" max="9999999999" :disabled="busy" /></VCol></VRow></div><div class="my-6"><VImg v-if="variant.photo_url && !variant.remove_photo" :src="variant.photo_url" height="100" max-width="160" contain class="mb-3"/><FileDropzone :model-value="variant.photo_file ?? []" @update:model-value="variant.photo_file=$event" :label="$ui('Foto varian (opsional)')" accept="image/png,image/jpeg,image/webp" :max-mb="5" :disabled="busy"/><VCheckbox v-if="variant.photo_url" v-model="variant.remove_photo" :label="$ui('Hapus foto khusus, gunakan foto produk')" :disabled="busy"/></div><div class="variant-pricing"><div class="variant-pricing-heading"><div><h3 class="text-subtitle-1 font-weight-medium">{{ t('Harga dan kemasan', 'Pricing and packaging') }}</h3><p class="text-body-2 text-medium-emphasis mt-1">{{ variant.custom_configuration ? t('Atur harga dan kemasan untuk varian ini.', 'Set prices and packaging for this variant.') : t('Mengikuti harga dan kemasan produk.', 'Uses product prices and packaging.') }}</p></div><VCheckbox v-model="variant.custom_configuration" :label="t('Atur khusus', 'Customize')" :disabled="busy" hide-details class="variant-custom-toggle" /></div><VRow class="mt-2"><VCol cols="12" sm="6"><NumberInput :precision="2" :model-value="variant.custom_configuration ? variant.selling_price : form.selling_price" @update:model-value="variant.selling_price = String($event)" :label="t('Harga jual varian', 'Variant sale price')" :placeholder="t('Mengikuti harga default', 'Use default price')" prefix="Rp" :disabled="busy || !variant.custom_configuration" /></VCol><VCol cols="12" sm="6"><NumberInput :precision="2" :model-value="variant.custom_configuration ? variant.cost_price : form.cost_price" @update:model-value="variant.cost_price = String($event)" :label="t('Harga pokok varian', 'Variant cost price')" :placeholder="t('Mengikuti harga default', 'Use default price')" prefix="Rp" :disabled="busy || !variant.custom_configuration" /></VCol></VRow>
                <h3 class="text-subtitle-2 mt-5 mb-3">{{ t('Kemasan varian', 'Variant packaging') }}</h3><PackagingPriceFields :model-value="variant.custom_configuration ? variant.packaging : configuration.packaging" :inventory="inventory" :disabled="busy || !variant.custom_configuration" @update:model-value="variant.packaging = $event" /></div><div v-if="!variant.id" class="variant-footer"><VBtn v-if="!variant.id" type="button" variant="text" color="error" prepend-icon="ri-delete-bin-line" :disabled="busy" @click="configuration.variants.splice(index, 1)">{{ t('Hapus varian baru', 'Remove new variant') }}</VBtn></div>
            </VExpansionPanelText></VExpansionPanel></VExpansionPanels>
        </VCardText></template></VCard>
            </div><div v-show="tab === 1" data-editor-tab="1">
        <VCard class="mt-6"><VCardTitle>{{ t('Add-on produk', 'Product add-ons') }}</VCardTitle><VCardText><VAutocomplete v-model="configuration.group_ids" :items="$uiOptions(groups)" item-title="name" item-value="id" :label="t('Grup add-on', 'Add-on groups')" multiple chips closable-chips :disabled="busy" /><p v-if="!groups.length" class="text-body-2 mt-3">{{ t('Belum ada grup add-on.', 'No add-on groups yet.') }} <RouterLink to="/add-ons">{{ t('Kelola add-on', 'Manage add-ons') }}</RouterLink></p><VList v-if="configuration.group_ids.length" class="mt-5" lines="two"><VListItem v-for="group in groups.filter(item => configuration.group_ids.includes(item.id))" :key="group.id" :title="group.name" :subtitle="$ui((group.options.filter(item => item.is_active).map(item => item.name + ' / ' + (item.unit ?? 'pcs') + ' · Rp ' + $number(item.price_delta)).join(' · ')))" /></VList></VCardText></VCard>
            </div>
        </form>
        <ProductPhoto v-if="tab === 0 && editing && current && merchant" :key="'photos-' + current.id" :merchant="merchant" :product="current" />
        <div class="product-editor-actions"><span class="text-body-2 text-medium-emphasis">{{ t('Semua tab disimpan bersama.', 'All tabs are saved together.') }}</span><div class="d-flex ga-3"><VBtn to="/products" variant="tonal" color="secondary" :disabled="busy">{{ t('Batal', 'Cancel') }}</VBtn><VBtn type="submit" form="product-editor-form" :loading="busy">{{ t('Simpan produk', 'Save product') }}</VBtn></div></div>
    </div>
    <VAlert v-else-if="error" type="error" variant="tonal">{{ error }}</VAlert><VProgressLinear v-else indeterminate :aria-label="$ui('Memuat produk')" />
</template>
<style scoped>
.product-editor-actions { position: sticky; bottom: 12px; z-index: 4; margin-top: 24px; padding: 16px 20px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; border: 1px solid rgba(var(--v-theme-on-surface), .12); border-radius: 8px; background: rgb(var(--v-theme-surface)); box-shadow: 0 4px 18px rgba(0,0,0,.08); }
.product-editor :deep(.v-input) { scroll-margin-block: 110px; }
@media (max-width: 599px) { .product-editor-actions { padding: 12px; justify-content: flex-end; } .product-editor-actions > span { display: none; } }
.variant-panels { gap: 16px; }
.variant-panels :deep(.v-expansion-panel) { border: 1px solid rgba(var(--v-theme-on-surface), .12); border-radius: 8px !important; overflow: hidden; }
.variant-panels :deep(.v-expansion-panel::after) { display: none; }
.variant-panels :deep(.v-expansion-panel-title) { padding: 20px 24px; }
.variant-panels :deep(.v-expansion-panel-text__wrapper) { padding: 0 24px 24px; }
.variant-identity { padding-top: 8px; }
.variant-pricing { margin-top: 24px; padding-top: 24px; border-top: 1px solid rgba(var(--v-theme-on-surface), .12); }
.variant-pricing-heading { display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; }
.variant-custom-toggle { flex: 0 0 auto; }
.variant-badges { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 4px; }
.variant-footer { display: flex; justify-content: flex-end; margin-top: 24px; padding-top: 16px; border-top: 1px solid rgba(var(--v-theme-on-surface), .12); }
@media (max-width: 599px) { .variant-panels :deep(.v-expansion-panel-title) { padding: 16px; } .variant-panels :deep(.v-expansion-panel-text__wrapper) { padding: 0 16px 16px; } }
.variant-summary { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.product-editor :deep(.v-card-title) { white-space: normal; }
</style>

<style scoped>.variant-identity{margin-bottom:24px}.variant-pricing{margin-top:24px}.variant-panels :deep(.v-row){row-gap:16px}.variant-panels :deep(.v-expansion-panel-text__wrapper){padding-top:24px;padding-bottom:24px}</style>
