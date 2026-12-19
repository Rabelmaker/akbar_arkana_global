<script setup lang="ts">
import { computed } from 'vue';
const props = defineProps<{ categories: { id: number; name: string; parent_id: number | null }[]; modelValue: number | null; subcategory: number | null }>();
const emit = defineEmits<{ 'update:modelValue': [value: number | null]; 'update:subcategory': [value: number | null] }>();
const children = computed(() => props.categories.filter(item => item.parent_id === props.modelValue && item.parent_id !== null));
function choose(value: number | null) { emit('update:subcategory', null); emit('update:modelValue', value); }
</script>
<template><VTabs :model-value="modelValue ?? 'all'" show-arrows :aria-label="$ui('Kategori produk')" class="mb-5" @update:model-value="choose($event === 'all' ? null : Number($event))"><VTab value="all">{{$ui("Semua produk")}}</VTab><VTab v-for="item in categories.filter(c => c.parent_id === null)" :key="item.id" :value="item.id">{{ item.name }}</VTab></VTabs><VSelect v-if="modelValue !== null && children.length" :model-value="subcategory" :label="$ui('Subkategori')" :items="$uiOptions([{ id: null, name: 'Semua subkategori' }, ...children])" item-title="name" item-value="id" class="mb-5" @update:model-value="emit('update:subcategory', $event)" /></template>
