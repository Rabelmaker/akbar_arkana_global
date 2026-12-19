<script setup lang="ts">
import { useId } from 'vue';
defineOptions({ inheritAttrs: false });
const props = defineProps<{ modelValue: boolean; title: string; ariaLabel?: string; disabled?: boolean; heading?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>();
const id = useId();
</script>
<template><div class="title-switch" v-bind="$attrs"><label :for="id"><span :class="heading ? 'text-h6' : 'text-body-1 font-weight-medium'">{{$ui(title)}}</span></label><VSwitch :id="id" :model-value="modelValue" :aria-label="ariaLabel || title" :disabled="disabled" hide-details density="compact" @update:model-value="emit('update:modelValue', !!$event)" /></div></template>
<style scoped>
.title-switch { display: flex; align-items: center; justify-content: space-between; gap: 16px; min-width: 0; width: 100%; }
.title-switch label { min-width: 0; white-space: normal; cursor: pointer; }
.title-switch :deep(.v-switch) { flex: 0 0 auto; margin: 0; }
</style>
