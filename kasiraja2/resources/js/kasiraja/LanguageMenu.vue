<script setup lang="ts">
import { usePreferences } from './preferences';
const preferences = usePreferences();
const languages = [{ code: 'id' as const, name: 'Bahasa Indonesia' }, { code: 'en' as const, name: 'English' }];
</script>
<template>
    <VMenu>
        <template #activator="{ props }"><VBtn v-bind="props" icon variant="text" color="secondary" :aria-label="preferences.t('Bahasa', 'Language')" class="language-trigger"><img :src="'/flags/' + preferences.locale + '.svg'" :alt="preferences.locale === 'id' ? 'Indonesia' : 'United Kingdom'" class="language-flag" /></VBtn></template>
        <VList :aria-label="$ui('Pilih bahasa')"><VListItem v-for="language in languages" :key="language.code" :title="language.name" :active="preferences.locale === language.code" color="primary" @click="preferences.locale = language.code"><template #prepend><img :src="'/flags/' + language.code + '.svg'" alt="" class="language-flag mr-3" /></template></VListItem></VList>
    </VMenu>
</template>
