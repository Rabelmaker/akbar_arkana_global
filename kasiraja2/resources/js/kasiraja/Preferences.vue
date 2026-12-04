<script setup lang="ts">
import { usePreferences } from './preferences';
import ThemeToggle from './ThemeToggle.vue';
import LanguageMenu from './LanguageMenu.vue';
const preferences = usePreferences();
</script>

<template>
    <div class="preferences-fields">
        <ThemeToggle /><LanguageMenu />
    </div>
</template>


