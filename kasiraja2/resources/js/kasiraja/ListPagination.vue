<script setup lang="ts">
import { usePreferences } from './preferences';
withDefaults(defineProps<{ modelValue: number; length: number; disabled?: boolean; pageSize?: number; sizes?: number[] }>(), { disabled: false, pageSize: 10, sizes: () => [10, 25, 50, 100] });
defineEmits<{ 'update:modelValue': [value: number]; 'update:pageSize': [value: number] }>();
const { t } = usePreferences();
</script>
<template>
    <nav class="list-pagination" :aria-label="t('Navigasi halaman data', 'Data pagination')">
        <div class="pagination-summary"><VSelect :model-value="pageSize" :items="$uiOptions(sizes)" :label="t('Baris per halaman', 'Rows per page')" :aria-label="t('Baris per halaman', 'Rows per page')" :disabled="disabled" density="compact" hide-details @update:model-value="$emit('update:pageSize', Number($event))" /><span class="text-body-2 text-medium-emphasis" role="status">{{ t('Halaman', 'Page') }} {{ modelValue }} {{ t('dari', 'of') }} {{ Math.max(1, length) }}</span></div>
        <VPagination :model-value="modelValue" :length="Math.max(1, length)" :total-visible="3" :disabled="disabled" color="secondary" active-color="primary" density="comfortable" size="small" @update:model-value="$emit('update:modelValue', $event)" />
    </nav>
</template>
<style scoped>
.pagination-summary { display: flex; align-items: center; flex-wrap: wrap; gap: 16px; }
.pagination-summary :deep(.v-select) { width: 160px; flex: 0 0 160px; }
.list-pagination { flex-wrap: wrap; gap: 20px; margin-top: 24px; padding-top: 28px; padding-bottom: 24px; }
.list-pagination :deep(.v-pagination__item--is-active .v-btn) { background: rgb(var(--v-theme-primary-surface)) !important; color: rgb(var(--v-theme-primary-ink)) !important; opacity: 1; }
.list-pagination :deep(.v-pagination__item--is-active .v-btn__underlay) { opacity: 0; }
.list-pagination :deep(.v-pagination__item--is-active .v-btn__overlay) { opacity: 0 !important; }
</style>
