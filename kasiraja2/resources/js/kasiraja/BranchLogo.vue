<script setup lang="ts">
import { apiFetch } from './http';

import { onUnmounted, ref, watch } from 'vue';
import FileDropzone from './FileDropzone.vue';
import { notify, confirmDelete } from './alerts';
const props = defineProps<{ merchant: number; url: string | null }>();
const emit = defineEmits<{ updated: [url: string | null] }>();
const files = ref<File[]>([]), preview = ref(''), busy = ref(false);
watch(files, value => { if (preview.value) URL.revokeObjectURL(preview.value); preview.value = value[0] ? URL.createObjectURL(value[0]) : ''; });
onUnmounted(() => { if (preview.value) URL.revokeObjectURL(preview.value); });
async function save(remove = false) {
    if (busy.value || (!remove && !files.value.length)) return;
    if (remove && !await confirmDelete('Hapus logo toko?')) return;
    busy.value = true;
    try {
        const data = new FormData(); if (files.value[0]) data.append('logo', files.value[0]);
        const response = await apiFetch('/api/v1/merchant-profile/' + props.merchant + '/logo', { method: remove ? 'DELETE' : 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' }, body: remove ? undefined : data });
        const body = await response.json(); if (!response.ok) throw new Error(Object.values(body.errors ?? {}).flat().join(' ') || body.message || 'Logo gagal disimpan.');
        emit('updated', body.logo_url); files.value = []; await notify('success', remove ? 'Logo toko dihapus.' : 'Logo toko berhasil disimpan.');
    } catch (error) { await notify('error', (error as Error).message); }
    finally { busy.value = false; }
}
</script>
<template>
    <VSheet border rounded class="pa-5 mb-6"><h3 class="text-subtitle-1 font-weight-medium mb-4">{{$ui("Logo toko")}}</h3><VRow align="center"><VCol cols="12" md="3"><div class="branch-logo-preview"><VImg v-if="preview || url" :src="preview || url!" contain alt="Logo toko" /><VIcon v-else icon="ri-store-2-line" color="secondary" size="40" /></div></VCol><VCol cols="12" md="9"><FileDropzone v-model="files" :label="$ui('Upload logo toko')" accept="image/png,image/jpeg,image/webp" :max-mb="3" :disabled="busy" /><p class="text-body-2 text-medium-emphasis my-3">{{$ui("PNG, JPG, atau WebP · maksimal 3 MB · 32–4096 piksel.")}}</p><div class="d-flex flex-wrap ga-3"><VBtn size="small" :loading="busy" :disabled="!files.length" @click="save()">{{$ui("Simpan logo")}}</VBtn><VBtn v-if="url" size="small" color="error" variant="tonal" :disabled="busy" @click="save(true)">{{$ui("Hapus logo")}}</VBtn></div></VCol></VRow></VSheet>
</template>
<style scoped>
.branch-logo-preview { display: flex; align-items: center; justify-content: center; width: 100%; height: 150px; border: 1px solid rgba(var(--v-theme-on-surface), .12); border-radius: 8px; padding: 16px; }
.branch-logo-preview :deep(.v-img) { max-height: 118px; }
</style>
