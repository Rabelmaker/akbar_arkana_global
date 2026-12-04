<script setup lang="ts">
import { usePreferences } from './preferences';
const preferences = usePreferences();
</script>
<template>
    <VBtn :icon="preferences.theme === 'dark' ? 'ri-moon-line' : 'ri-sun-line'" variant="text" color="secondary"
        :aria-label="preferences.theme === 'dark' ? preferences.t('Aktifkan tema terang', 'Switch to light theme') : preferences.t('Aktifkan tema gelap', 'Switch to dark theme')"
        :title="preferences.theme === 'dark' ? preferences.t('Tema gelap', 'Dark theme') : preferences.t('Tema terang', 'Light theme')"
        class="theme-toggle" @click="preferences.toggleTheme" />
</template>
