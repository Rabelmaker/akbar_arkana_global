<script setup lang="ts">
import { apiFetch } from './http';

import FileDropzone from './FileDropzone.vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { type Product } from './catalogApi';
import { usePreferences } from './preferences';

const props = defineProps<{ merchant: number; product: Product }>();
const { t } = usePreferences();
const current = ref(props.product.photo_url);
type GalleryPhoto = { key: string; is_primary: boolean; photo_url: string; thumbnail_url: string };
type Gallery = { photo_url: string | null; photos: GalleryPhoto[]; limit: number };
const photos = ref<GalleryPhoto[]>([]);
const limit = ref<number>();
const picked = ref<File>();
const preview = ref('');
const files = ref<File[]>([]);
const busy = ref(false);
const error = ref('');
const notice = ref('');
const shown = computed(() => preview.value || current.value);
const endpoint = '/api/v1/catalog/' + props.merchant + '/products/' + props.product.id + '/photo';
const types = ['image/jpeg', 'image/png', 'image/webp'];

function applyGallery(gallery: Gallery) {
    current.value = gallery.photo_url;
    photos.value = gallery.photos;
    limit.value = gallery.limit;
}

onMounted(async () => {
    busy.value = true;
    try {
        const response = await apiFetch(endpoint + 's', { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error();
        applyGallery(await response.json());
    } catch {
        error.value = t('Galeri foto gagal dimuat.', 'Could not load the photo gallery.');
    } finally {
        busy.value = false;
    }
});

function clearSelection(resetInput = true) {
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = '';
    picked.value = undefined;
    if (resetInput) files.value = [];
}

function select(selected: File[]) {
    files.value = selected;
    const file = selected[0];
    clearSelection(false);
    error.value = '';
    notice.value = '';
    if (!file) return;
    if (!types.includes(file.type) || file.size > 5 * 1024 * 1024) {
        clearSelection();
        error.value = t('Pilih JPG, PNG, atau WebP hingga 5 MB.', 'Choose a JPG, PNG, or WebP up to 5 MB.');
        return;
    }
    picked.value = file;
    preview.value = URL.createObjectURL(file);
}

async function save(action: 'replace' | 'append' | 'remove' | 'primary' = 'replace', key?: string) {
    const upload = action === 'replace' || action === 'append';
    if (busy.value || (upload && !picked.value)) return;
    busy.value = true;
    error.value = '';
    notice.value = '';
    try {
        const body = new FormData();
        if (upload && picked.value) body.append('photo', picked.value);
        const path = key ? endpoint + 's/' + key + (action === 'primary' ? '/primary' : '') : endpoint + (action === 'append' ? 's' : '');
        const response = await apiFetch(path, {
            method: upload ? 'POST' : action === 'primary' ? 'PUT' : 'DELETE',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
            },
            body: upload ? body : undefined,
        });
        if (!response.ok) {
            const detail = await response.json().catch(() => ({}));
            error.value = detail.code === 'product_catalog_inactive'
                ? t('Langganan tenant belum aktif.', 'The tenant subscription is inactive.')
                : detail.code === 'product_photo_limit'
                    ? t('Galeri sudah mencapai batas foto.', 'The gallery has reached its photo limit.')
                    : response.status === 413
                    ? t('Foto terlalu besar untuk diunggah.', 'The photo is too large to upload.')
                    : response.status === 422
                        ? t('Gunakan JPG, PNG, atau WebP hingga 5 MB dan 3200 × 3200 piksel.', 'Use JPG, PNG, or WebP up to 5 MB and 3200 × 3200 pixels.')
                        : t('Foto gagal diperbarui. Coba lagi.', 'Could not update the photo. Try again.');
            return;
        }
        applyGallery(await response.json());
        clearSelection();
        notice.value = action === 'remove' ? t('Foto produk dihapus.', 'Product photo removed.')
            : action === 'primary' ? t('Foto utama diperbarui.', 'Primary photo updated.')
                : t('Foto produk tersimpan.', 'Product photo saved.');
    } catch {
        error.value = t('Koneksi gagal. Coba lagi.', 'Connection failed. Try again.');
    } finally {
        busy.value = false;
    }
}

onBeforeUnmount(clearSelection);
</script>

<template>
    <VCard class="mt-6">
        <VCardTitle>{{ t('Foto produk', 'Product photo') }}</VCardTitle>
        <VCardText>
            <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
            <VAlert v-if="notice" type="success" variant="tonal" class="mb-6" role="status">{{ notice }}</VAlert>
            <VRow>
                <VCol cols="12" md="4">
                    <VSheet rounded border class="product-photo-preview">
                        <VImg v-if="shown" eager :src="shown" :alt="t('Foto ', 'Photo of ') + product.name" :aspect-ratio="4 / 3" contain />
                        <VIcon v-else icon="ri-image-line" size="40" color="secondary" />
                    </VSheet>
                </VCol>
                <VCol cols="12" md="8">
                    <form @submit.prevent="save()">
                        <FileDropzone :model-value="files" :label="t('Pilih foto produk', 'Choose a product photo')" accept="image/jpeg,image/png,image/webp" :disabled="busy" @update:model-value="select" />
                        <p id="product-photo-help" class="text-body-2 text-medium-emphasis my-4">{{ t('JPG, PNG, atau WebP. Maksimum 5 MB dan 3200 × 3200 piksel.', 'JPG, PNG, or WebP. Up to 5 MB and 3200 × 3200 pixels.') }}</p>
                        <div class="d-flex flex-wrap ga-3">
                            <VBtn type="submit" :loading="busy" :disabled="!picked">{{ current ? t('Ganti foto utama', 'Replace primary photo') : t('Simpan foto', 'Save photo') }}</VBtn>
                            <VBtn v-if="picked && current" variant="tonal" :disabled="busy || (limit !== undefined && photos.length >= limit)" @click="save('append')">{{ t('Tambahkan ke galeri', 'Add to gallery') }}</VBtn>
                            <VBtn v-if="picked" color="secondary" variant="tonal" :disabled="busy" @click="clearSelection()">{{ t('Batal', 'Cancel') }}</VBtn>
                            <VBtn v-else-if="current" color="error" variant="tonal" :disabled="busy || !photos.some(photo => photo.is_primary)" @click="save('remove', photos.find(photo => photo.is_primary)?.key)">{{ t('Hapus foto', 'Remove photo') }}</VBtn>
                        </div>
                    </form>
                </VCol>
            </VRow>
            <template v-if="photos.length">
                <VDivider class="my-6" />
                <h3 class="text-subtitle-1 mb-4">{{ t('Galeri', 'Gallery') }} <span class="text-medium-emphasis">({{ $number(photos.length) }} / {{ limit }})</span></h3>
                <VRow>
                    <VCol v-for="(photo, index) in photos" :key="photo.key" cols="12" sm="6" lg="3">
                        <VSheet border rounded class="pa-3">
                            <VImg eager :src="photo.thumbnail_url" :aspect-ratio="4 / 3" alt="" contain class="mb-3" />
                            <div class="text-body-2 mb-2">{{ t('Foto', 'Photo') }} {{ index + 1 }}</div>
                            <div class="gallery-actions"><VChip v-if="photo.is_primary" size="small" color="primary" label>{{ t('Foto utama', 'Primary photo') }}</VChip>
                            <VBtn v-else variant="tonal" size="small" :disabled="busy" @click="save('primary', photo.key)">{{ t('Jadikan utama', 'Set as primary') }}</VBtn>
                            <VBtn variant="text" size="small" color="error" :disabled="busy" icon="ri-delete-bin-line" :aria-label="t('Hapus dari galeri', 'Remove from gallery')" :title="$ui('Hapus dari galeri')" @click="save('remove', photo.key)"></VBtn></div>
                        </VSheet>
                    </VCol>
                </VRow>
            </template>
        </VCardText>
    </VCard>
</template>



<style scoped>
.gallery-actions { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-top: 12px; }
.gallery-actions :deep(.v-btn--icon) { flex: 0 0 32px; width: 32px; height: 32px; }
</style>
