<script setup lang="ts">
import type { InventoryChoice, PackagingPrice } from './productConfiguration';
import { usePreferences } from './preferences';
const props = defineProps<{ modelValue: PackagingPrice[]; inventory: InventoryChoice[]; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [rows: PackagingPrice[]] }>();
const { t } = usePreferences();
</script>
<template>
    <p v-if="!modelValue.length" class="text-body-2 text-medium-emphasis mb-4">{{ t('Belum ada kemasan yang dipilih.', 'No packaging selected.') }}</p>
    <VSheet v-for="(row, index) in modelValue" :key="index" border rounded class="pa-4 mb-4">
        <div class="d-flex align-start ga-3"><div class="flex-grow-1" style="min-width:0"><VAutocomplete v-model="row.inventory_item_id" :items="inventory.filter(item => item.kind === 'packaging')" :item-title="(item: InventoryChoice) => item.name + (item.size ? ' · ' + item.size : '') + (item.is_asset ? ' · Aset' : '')" item-value="id" :label="t('Kemasan', 'Packaging')" :disabled="disabled" />
        <div class="mt-3"><TitleSwitch :model-value="row.price_included !== false" :title="t('Include harga kemasan', 'Packaging price included')" :disabled="disabled" @update:model-value="row.price_included = $event" /></div>
        <p class="text-caption text-medium-emphasis mb-0">{{ t('Harga kemasan', 'Packaging price') }}: Rp {{ $number(inventory.find(item => item.id === row.inventory_item_id)?.selling_price ?? 0) }} · {{ row.price_included !== false ? t('Sudah termasuk harga produk', 'Already included in product price') : t('Ditambahkan saat checkout', 'Added at checkout') }}</p>
        </div><VBtn type="button" icon="ri-close-line" variant="text" color="error" size="small" :aria-label="t('Hapus pilihan kemasan', 'Remove packaging choice')" :disabled="disabled" @click="emit('update:modelValue', props.modelValue.filter((_, i) => i !== index))" /></div>
    </VSheet>
    <VBtn type="button" variant="tonal" prepend-icon="ri-add-line" :disabled="disabled || modelValue.length >= 100" @click="emit('update:modelValue', [...modelValue, { inventory_item_id: null, quantity: '1', use_master_price: true, price_included: true }])">{{ t('Pilih kemasan', 'Select packaging') }}</VBtn>
</template>
