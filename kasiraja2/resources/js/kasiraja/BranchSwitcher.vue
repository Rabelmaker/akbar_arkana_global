<script setup lang="ts">
import { computed } from 'vue';
import { useMerchantContext } from './merchantContext';
import { usePreferences } from './preferences';
const merchants = useMerchantContext();
const preferences = usePreferences();
const selected = computed(() => merchants.context?.merchants.find(item => item.id === merchants.context?.active_merchant_id));
</script>
<template>
    <div class="branch-switcher d-flex align-center" :aria-label="preferences.t('Toko aktif', 'Active store')" :title="selected?.name" role="status">
        <VAvatar size="30" rounded color="primary" variant="tonal" class="branch-symbol"><VIcon icon="ri-store-2-line" size="18" /></VAvatar>
        <span class="branch-content"><span class="branch-caption">{{ preferences.t('Toko aktif', 'Active store') }}</span><span class="branch-name">{{ selected?.name ?? preferences.t('Memuat toko…', 'Loading branch…') }}</span></span>
    </div>
</template>
