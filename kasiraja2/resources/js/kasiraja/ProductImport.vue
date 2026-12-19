<script setup lang="ts">
import { apiFetch } from './http';

import FileDropzone from './FileDropzone.vue';
import { computed, ref } from 'vue';
import ListPagination from './ListPagination.vue';
import { useArrayPagination } from './useArrayPagination';
import { useMerchantContext } from './merchantContext';
import { usePreferences } from './preferences';

const context = useMerchantContext();
const { t } = usePreferences();
const merchant = computed(() => context.context?.active_merchant_id);
const selected = ref<File>();
const mode = ref<'create' | 'prices'>('create');
type Prices = { selling_price: string; cost_price: string | null };
type Preview = {
    can_import: boolean;
    quota_ok: boolean;
    preview_token?: string | null;
    rows: { row: number; sku: string | null; errors: string[]; changes?: { before: Prices; after: Prices } }[];
};
const preview = ref<Preview>();
const previewRows = computed(() => preview.value?.rows ?? []);
const { listRows, listPage, listLast, listSize } = useArrayPagination(previewRows);
const notice = ref('');
const error = ref('');
const busy = ref(false);

function resetPreview() {
    listPage.value = 1;
    preview.value = undefined;
    notice.value = '';
    error.value = '';
}

function select(files: File[]) {
    selected.value = files[0];
    resetPreview();
}

async function submit(commit: boolean) {
    if (!selected.value || !merchant.value || busy.value || (commit && !preview.value?.can_import)) return;
    busy.value = true;
    notice.value = '';
    error.value = '';
    if (!commit) preview.value = undefined;
    try {
        const body = new FormData();
        body.append('file', selected.value);
        body.append('mode', mode.value);
        if (commit && preview.value?.preview_token) body.append('preview_token', preview.value.preview_token);
        const response = await apiFetch('/api/v1/catalog/' + merchant.value + '/product-csv/' + (commit ? 'import' : 'preview'), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
            },
            body,
        });
        const data = await response.json();
        if (commit && response.ok) {
            notice.value = mode.value === 'prices'
                ? t('Harga diperbarui: ', 'Prices updated: ') + data.updated + ' · ' + t('Tanpa perubahan: ', 'Unchanged: ') + data.unchanged
                : t('Produk berhasil diimpor: ', 'Products imported: ') + data.imported;
            preview.value = undefined;
            return;
        }
        if (Array.isArray(data.rows)) {
            preview.value = data;
            if (data.code === 'product_price_preview_changed') {
                error.value = t('Harga berubah sejak pratinjau. Periksa nilai terbaru sebelum menyimpan lagi.', 'Prices changed since the preview. Review the latest values before saving again.');
            }
        } else {
            error.value = data.message ?? t('Berkas tidak dapat diproses.', 'Could not process the file.');
        }
    } catch {
        error.value = t('Berkas gagal diproses. Coba lagi.', 'Could not process the file. Please try again.');
    } finally {
        busy.value = false;
    }
}

async function downloadTemplate(format: 'csv' | 'xlsx') {
    if (!merchant.value) return;
    try {
        const response = await apiFetch('/api/v1/catalog/' + merchant.value + '/product-csv/template?format=' + format, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error();
        const url = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = url;
        link.download = 'template-produk.' + format;
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch {
        error.value = t('Template gagal diunduh.', 'Could not download the template.');
    }
}
</script>

<template>
    <div class="page-heading"><h1 class="text-h5 font-weight-medium">{{ t('Impor produk', 'Import products') }}</h1><VBtn to="/products" variant="tonal" color="secondary" prepend-icon="ri-arrow-left-line">{{ t('Kembali ke produk', 'Back to products') }}</VBtn></div>
    <VCard>
        <VCardTitle>{{ t('Unggah berkas', 'Upload file') }}</VCardTitle>
        <VCardText>
            <p class="text-body-1 text-medium-emphasis mb-4">{{ mode === 'prices'
                ? t('Mulai dari hasil ekspor. Pertahankan SKU dan ubah harga jual atau harga pokok. Kolom harga pokok kosong mempertahankan nilai saat ini.', 'Start with a catalog export. Keep the SKU and change the sale or cost price. A blank cost price keeps its current value.')
                : t('Gunakan template CSV atau XLSX dan kode dari halaman Kategori atau Subkategori. Tambahkan hingga 100 produk per berkas. SKU yang sudah ada akan ditolak.', 'Use the CSV or XLSX template and codes from Categories or Subcategories. Add up to 100 products per file. Existing SKUs are rejected.') }}</p>
            <div class="d-flex flex-wrap ga-3 mb-6"><VBtn variant="tonal" size="small" prepend-icon="ri-download-2-line" :disabled="!merchant" @click="downloadTemplate('csv')">{{ t('Unduh template CSV', 'Download CSV template') }}</VBtn><VBtn variant="tonal" size="small" prepend-icon="ri-download-2-line" :disabled="!merchant" @click="downloadTemplate('xlsx')">{{ t('Unduh template XLSX', 'Download XLSX template') }}</VBtn></div>
            <form @submit.prevent="submit(false)">
                <VRow>
                    <VCol cols="12" md="4"><VSelect v-model="mode" :label="t('Mode impor', 'Import mode')" :items="$uiOptions([{ value: 'create', title: t('Tambah produk baru', 'Add new products') }, { value: 'prices', title: t('Perbarui harga', 'Update prices') }])" :disabled="busy" @update:model-value="resetPreview" /></VCol>
                    <VCol cols="12" md="8"><FileDropzone :model-value="selected ? [selected] : []" :label="t('Berkas CSV atau XLSX', 'CSV or XLSX file')" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" :disabled="busy" @update:model-value="select" /></VCol>
                    <VCol cols="12"><VBtn type="submit" :loading="busy" :disabled="!selected || !merchant">{{ t('Periksa berkas', 'Validate file') }}</VBtn></VCol>
                </VRow>
            </form>
            <VAlert v-if="error" type="error" variant="tonal" class="mt-6" role="alert">{{ error }}</VAlert>
            <VAlert v-if="notice" type="success" variant="tonal" class="mt-6" role="status">{{ notice }}</VAlert>
        </VCardText>
    </VCard>
    <VCard v-if="preview" class="mt-6">
        <VCardTitle>{{ t('Pratinjau validasi', 'Validation preview') }}</VCardTitle>
        <VAlert v-if="!preview.quota_ok" type="warning" variant="tonal" class="mx-6 my-4" role="status">{{ t('Langganan atau kuota produk tidak mengizinkan impor ini.', 'The subscription or product quota does not allow this import.') }}</VAlert>
        <VTable class="d-none d-md-block">
            <thead><tr><th scope="col">{{ t('Baris data', 'Data row') }}</th><th scope="col">{{$ui("SKU")}}</th><th v-if="mode === 'prices'" scope="col">{{ t('Harga jual', 'Sale price') }}</th><th v-if="mode === 'prices'" scope="col">{{ t('Harga pokok', 'Cost price') }}</th><th scope="col">{{ t('Hasil', 'Result') }}</th></tr></thead>
            <tbody><tr v-for="row in listRows" :key="row.row">
                <td>{{ row.row }}</td><td>{{ row.sku }}</td>
                <td v-if="mode === 'prices'"><span v-if="row.changes">{{ row.changes.before.selling_price }} → {{ row.changes.after.selling_price }}</span></td>
                <td v-if="mode === 'prices'"><span v-if="row.changes">{{ row.changes.before.cost_price ?? '–' }} → {{ row.changes.after.cost_price ?? '–' }}</span></td>
                <td><VChip v-if="!row.errors.length" color="success" size="small" label>{{ t('Valid', 'Valid') }}</VChip><span v-else class="text-error">{{ row.errors.join(' · ') }}</span></td>
            </tr></tbody>
        </VTable>
        <VExpansionPanels variant="accordion" class="d-md-none">
            <VExpansionPanel v-for="row in listRows" :key="row.row" elevation="0">
                <VExpansionPanelTitle><span class="row-number mr-3">{{ row.row }}.</span>{{ row.sku ?? $ui('Tanpa SKU') }}</VExpansionPanelTitle>
                <VExpansionPanelText><p class="text-body-2 mb-3">{{ row.errors.length ? row.errors.join(' · ') : t('Valid', 'Valid') }}</p><template v-if="row.changes"><dl class="record-details"><dt>{{$ui("Harga jual")}}</dt><dd>{{ row.changes.before.selling_price }} → {{ row.changes.after.selling_price }}</dd><dt>{{$ui("Harga pokok")}}</dt><dd>{{ row.changes.before.cost_price ?? '–' }} → {{ row.changes.after.cost_price ?? '–' }}</dd></dl></template></VExpansionPanelText>
            </VExpansionPanel>
        </VExpansionPanels>
        <ListPagination v-model:page-size="listSize" v-model="listPage" :length="listLast" :disabled="busy" />
        <VCardText><VBtn :disabled="!preview.can_import" :loading="busy" @click="submit(true)">{{ mode === 'prices' ? t('Simpan perubahan harga', 'Save price updates') : t('Impor produk', 'Import products') }}</VBtn></VCardText>
    </VCard>
</template>


