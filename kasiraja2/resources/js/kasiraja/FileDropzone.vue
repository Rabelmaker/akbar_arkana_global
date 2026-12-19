<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { usePreferences } from './preferences';
const props = withDefaults(defineProps<{ modelValue: File[]; label: string; accept: string; disabled?: boolean; multiple?: boolean; maxFiles?: number; maxMb?: number }>(), { maxFiles: 1, maxMb: 5 });
const emit = defineEmits<{ 'update:modelValue': [files: File[]] }>();
const { t } = usePreferences();
const input = ref<HTMLInputElement>(), dragging = ref(false), error = ref('');
const previews = ref<{ file: File; url: string }[]>([]);
function release() { previews.value.forEach(item => { if (item.url) URL.revokeObjectURL(item.url); }); }
watch(() => props.modelValue, files => { release(); previews.value = files.map(file => ({ file, url: file.type.startsWith('image/') ? URL.createObjectURL(file) : '' })); }, { immediate: true });
onBeforeUnmount(release);
function select(files: FileList | File[] | null) {
    dragging.value = false; if (props.disabled || !files) return;
    error.value = '';
    const chosen = Array.from(files), allowed = props.accept.split(',').map(item => item.trim());
    if (chosen.some(file => file.size > props.maxMb * 1024 * 1024 || !allowed.some(type => type.startsWith('.') ? file.name.toLowerCase().endsWith(type.toLowerCase()) : type.endsWith('/*') ? file.type.startsWith(type.slice(0, -1)) : file.type === type))) { error.value = t('Format atau ukuran berkas tidak sesuai.', 'Invalid file format or size.'); return; }
    const result = props.multiple ? [...props.modelValue, ...chosen] : chosen.slice(0, 1);
    if (result.length > props.maxFiles) { error.value = t('Maksimum ', 'Maximum ') + props.maxFiles + t(' berkas.', ' files.'); return; }
    emit('update:modelValue', result); if (input.value) input.value.value = '';
}
</script>
<template>
    <div class="file-dropzone" :class="{ 'is-dragging': dragging, 'is-disabled': disabled }" @dragover.prevent="dragging = !disabled" @dragleave.prevent="dragging = false" @drop.prevent="select($event.dataTransfer?.files ?? null)">
        <input ref="input" type="file" hidden tabindex="-1" :aria-label="$ui((label))" :accept="accept" :multiple="multiple" :disabled="disabled" @change="select(($event.target as HTMLInputElement).files)" />
        <VIcon icon="ri-upload-cloud-2-line" color="primary" size="36" /><h3 class="text-subtitle-1 mt-3 mb-2">{{ label }}</h3>
        <p class="text-body-2 text-medium-emphasis mb-4">{{ t('Tarik berkas ke sini atau pilih dari perangkat', 'Drop files here or choose from your device') }}</p>
        <VBtn type="button" variant="tonal" :disabled="disabled" @click="input?.click()">{{ t('Pilih berkas', 'Choose files') }}</VBtn>
        <p class="text-caption text-medium-emphasis mt-3 mb-0">{{ t('Maksimum', 'Maximum') }} {{ maxMb }} {{$ui("MB")}}{{ multiple ? ' · ' + maxFiles + t(' berkas', ' files') : '' }}</p>
    </div>
    <VAlert v-if="error" type="error" variant="tonal" class="mt-3" role="alert">{{ error }}</VAlert>
    <div v-if="previews.length" class="d-flex flex-wrap ga-3 mt-4">
        <VSheet v-for="(item, index) in previews" :key="index" border rounded class="dropzone-file pa-3"><VImg v-if="item.url" eager :src="item.url" height="84" contain class="mb-2" /><div class="d-flex align-center ga-2"><span class="text-body-2 text-truncate">{{ item.file.name }}</span><VBtn type="button" icon="ri-close-line" variant="text" size="x-small" :disabled="disabled" :aria-label="t('Hapus berkas ', 'Remove file ') + item.file.name" @click="emit('update:modelValue', modelValue.filter((_, i) => i !== index))" /></div></VSheet>
    </div>
</template>
<style scoped>
.file-dropzone { padding: 26px 20px; border: 2px dashed rgba(var(--v-theme-on-surface), .22); border-radius: 8px; text-align: center; transition: background-color .18s ease, border-color .18s ease; }
.file-dropzone.is-dragging { border-color: rgb(var(--v-theme-primary)); background: rgba(var(--v-theme-primary), .08); }
.file-dropzone.is-disabled { opacity: .6; }
.dropzone-file { width: 180px; max-width: 100%; }
.dropzone-file span { min-width: 0; flex: 1; }
</style>
