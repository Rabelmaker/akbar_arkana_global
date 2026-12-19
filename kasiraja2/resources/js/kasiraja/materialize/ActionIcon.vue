<script setup lang="ts">
withDefaults(defineProps<{label:string;icon:string;color?:string;disabled?:boolean;loading?:boolean}>(),{color:'primary',disabled:false,loading:false})
const emit=defineEmits<{click:[]}>()
</script>
<template><VTooltip :text="label" location="top"><template #activator="{props}"><VBtn v-bind="props" :icon="icon" :aria-label="label" :color="color" :disabled="disabled" :loading="loading" variant="text" width="44" height="44" class="row-action" @click="emit('click')"/></template></VTooltip></template>
