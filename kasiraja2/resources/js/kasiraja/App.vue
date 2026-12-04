<script setup lang="ts">
import {defineAsyncComponent} from 'vue';
const GuidedTour=defineAsyncComponent(()=>import('./GuidedTour.vue'));
import { watch } from 'vue';
import { useTheme } from 'vuetify';
import { usePreferences } from './preferences';

const preferences = usePreferences();
const theme = useTheme();
function applyTheme() {
    theme.global.name.value = preferences.theme;
}
watch(() => preferences.theme, applyTheme, { immediate: true });
</script>

<template>
    <VApp class="materialize-app"><RouterView /><GuidedTour /></VApp>
</template>
