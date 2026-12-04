<script setup lang="ts">
import { defineAsyncComponent } from 'vue';
const BranchSettings = defineAsyncComponent(() => import('./BranchSettings.vue'));
import { useMerchantContext } from './merchantContext';

import { usePreferences } from './preferences';

const props = defineProps<{ page: string }>();
const preferences = usePreferences();
const merchantContext = useMerchantContext();
const { t } = preferences;
const titles: Record<string, [string, string]> = {
    roles: ['Peran dan izin', 'Roles and permissions'],
    'merchant/settings': ['Pengaturan toko', 'Store settings'],
};
</script>

<template>
    <div class="page-heading">
        <h1 class="text-h5 font-weight-medium">{{ t(...titles[page]) }}</h1>
        <VChip v-if="!['roles', 'merchant/settings'].includes(page) || !merchantContext.context" color="secondary" size="small" label>{{ t('Pratinjau · data contoh', 'Preview · sample data') }}</VChip>
    </div>
    <BranchSettings />
</template>


