<script setup lang="ts">
defineProps<{label:string;compact:boolean}>()
defineOptions({inheritAttrs:false})
</script>
<template>
<VTooltip :disabled="!compact" location="end" :text="label">
    <template #activator="{props:tip}">
        <VListItem v-bind="{...$attrs,...tip}" :title="compact?undefined:label" :aria-label="label"/>
    </template>
</VTooltip>
</template>
