<script setup lang="ts">
import { apiFetch } from './http';

import {defineAsyncComponent} from 'vue';
const GuidedTour=defineAsyncComponent(()=>import('./GuidedTour.vue'));
import {useRoute} from 'vue-router';
const translationRoute=useRoute();
import {useMerchantContext} from './merchantContext';
import { watch } from 'vue';
import { useTheme } from 'vuetify';
import { usePreferences } from './preferences';

const preferences = usePreferences();
const theme = useTheme();
const context=useMerchantContext();let translationVersion=0;watch(()=>[context.context?.active_merchant_id,preferences.locale,translationRoute.path],async()=>{const version=++translationVersion;preferences.catalog={};const merchant=context.context?.active_merchant_id;if(!merchant||preferences.locale!=='en')return;const r=await apiFetch('/api/v1/catalog-translations/'+merchant,{headers:{Accept:'application/json'}});if(r.ok){const d=await r.json();if(version===translationVersion)preferences.catalog=d.texts;}},{immediate:true});
function applyTheme() {
    theme.global.name.value = preferences.theme;
}
watch(() => preferences.theme, applyTheme, { immediate: true });
</script>

<template>
    <VApp class="materialize-app"><RouterView /><GuidedTour /></VApp>
</template>
