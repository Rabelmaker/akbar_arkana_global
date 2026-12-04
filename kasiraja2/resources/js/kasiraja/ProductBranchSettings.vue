<script setup lang="ts">
import { ref } from 'vue';
import { catalogRequest, type Product } from './catalogApi';
import { usePreferences } from './preferences';

const props = defineProps<{ merchant: number; merchantName: string; product: Product }>();
const emit = defineEmits<{ saved: [] }>();
const { t } = usePreferences();
const price = ref(props.product.branch_selling_price ?? '');
const available = ref(props.product.branch_is_available);
const busy = ref(false);
const error = ref('');
const notice = ref('');

async function save() {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    notice.value = '';
    try {
        const response = await catalogRequest(props.merchant, 'products/' + props.product.id + '/branch', 'PUT', {
            selling_price: price.value === '' ? null : price.value,
            is_available: available.value,
        });
        if (!response.ok) {
            const body = await response.json().catch(() => ({}));
            error.value = body.code === 'product_catalog_inactive'
                ? t('Langganan tenant belum aktif.', 'The tenant subscription is inactive.')
                : body.message ?? t('Pengaturan toko gagal disimpan.', 'Could not save branch settings.');
            return;
        }
        notice.value = t('Pengaturan toko tersimpan.', 'Store settings saved.');
        emit('saved');
    } catch {
        error.value = t('Koneksi gagal. Coba lagi.', 'Connection failed. Please try again.');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <VCard class="mt-6">
        <VCardTitle>{{ t('Harga dan ketersediaan per toko', 'Branch pricing and availability') }}</VCardTitle>
        <VCardSubtitle class="pb-2">{{ merchantName }}</VCardSubtitle>
        <VCardText>
            <form @submit.prevent="save">
                <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
                <VAlert v-if="notice" type="success" variant="tonal" class="mb-6" role="status">{{ notice }}</VAlert>
                <VRow>
                    <VCol cols="12" md="6"><NumberInput :precision="2" v-model="price" :label="t('Harga jual toko', 'Branch sale price')"  prefix="Rp" step="0.01" min="0" max="9999999999.99" :hint="t('Kosongkan untuk mengikuti harga dasar produk.', 'Leave empty to use the base product price.')" persistent-hint /></VCol>
                    <VCol cols="12" md="6"><TitleSwitch v-model="available" :title="t('Tersedia di toko ini', 'Available at this branch')" /><p v-if="!product.is_active || product.classification_archived" class="text-body-2 text-medium-emphasis mt-3">{{ t('Produk juga harus aktif dan memiliki kategori aktif agar tersedia.', 'The product and its category must also be active.') }}</p></VCol>
                    <VCol cols="12"><VBtn type="submit" :loading="busy">{{ t('Simpan pengaturan toko', 'Save branch settings') }}</VBtn></VCol>
                </VRow>
            </form>
        </VCardText>
    </VCard>
</template>


