<script setup lang="ts">
import { computed, onMounted } from 'vue';
import { useAccount } from './account';
import SignOut from './SignOut.vue';
const account = useAccount();
const initials = computed(() => account.user?.name.split(' ').filter(Boolean).slice(0, 2).map(word => word[0]).join('').toUpperCase() ?? '');
onMounted(() => { void account.load().catch(() => {}); });
</script>
<template>
    <VMenu location="bottom end" :width="300" :max-width="'calc(100vw - 32px)'" :offset="12">
        <template #activator="{ props }"><VBtn v-bind="props" icon variant="text" :aria-label="$ui('Akun')"><VAvatar color="primary" variant="tonal" size="38"><span v-if="initials" class="text-body-2 font-weight-medium">{{ initials }}</span><VIcon v-else icon="ri-user-line" /></VAvatar></VBtn></template>
        <VList class="account-menu" :aria-label="$ui('Menu akun')"><div class="d-flex align-center ga-3 pa-4"><VAvatar color="primary" variant="tonal" size="42">{{ initials }}</VAvatar><div class="account-menu-identity"><p class="text-subtitle-1 font-weight-medium mb-1">{{ account.user?.name ?? $ui('Akun saya') }}</p><p class="text-body-2 text-medium-emphasis mb-0">{{ account.user?.email }}</p></div></div><VDivider class="mb-2" /><VListItem to="/settings/profile" :title="$ui('Profil saya')" prepend-icon="ri-user-line" /><VListItem to="/settings/security" :title="$ui('Keamanan akun')" prepend-icon="ri-lock-line" /><VDivider class="my-2" /><SignOut /></VList>
    </VMenu>
</template>
<style scoped>.account-menu-identity { min-width: 0; overflow-wrap: anywhere; }.account-menu :deep(.v-list-item) { margin-inline: 8px; border-radius: 6px; }</style>
