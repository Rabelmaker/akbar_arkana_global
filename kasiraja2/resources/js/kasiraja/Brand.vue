<script setup lang="ts">
defineProps<{ to?: string; compact?: boolean; tagline?: boolean }>()
</script>
<template>
    <RouterLink :to="to || '/'"  class="app-brand-link" :class="{ 'brand-compact': compact }" aria-label="rejify">
        <img v-for="mode in ['light', 'dark']" :key="mode" :class="'brand-logo brand-' + mode"
             :src="'/branding/rejify/rejify-' + mode + '.svg'" alt="rejify" width="810" height="243">
        <span v-if="tagline">Checkout made simple.</span>
    </RouterLink>
</template>
<style scoped>
.app-brand-link { width: min(190px, 100%); height: auto; text-align: center; color: inherit; text-decoration: none !important; }
.app-brand-link.brand-compact { width: 112px; }
.app-brand-link .brand-logo { height: auto; vertical-align: middle; }
span { display: block; font-size: 12px; letter-spacing: .055em; line-height: 1.3; margin-top: 3px; font-weight: 500; }
</style>
