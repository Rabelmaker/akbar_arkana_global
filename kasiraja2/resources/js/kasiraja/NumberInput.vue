<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { usePreferences } from './preferences';
import { canonicalNumber, localNumber, separators } from './numberFormat';
defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{ modelValue?: string | number | null; precision?: number; signed?: boolean }>(), { precision: 2, signed: false });
const emit = defineEmits<{ 'update:modelValue': [value: string | number] }>();
const preferences = usePreferences(), active = ref(false), text = ref(''), invalid = ref('');
const field = ref<{ $el: HTMLElement }>();
const locale = computed(() => preferences.locale);
function refresh() { text.value = localNumber(props.modelValue, props.precision, locale.value, active.value); }
watch([() => props.modelValue, locale], refresh, { immediate: true });
function input(value: string, caret?: number) {
    const native = field.value?.$el.querySelector('input');
    const start = caret ?? native?.selectionStart ?? value.length;
    const { group } = separators(locale.value);
    const significant = value.slice(0, start).split(group).join('').length;
    const parsed = canonicalNumber(value, locale.value);
    if (parsed === null || !props.signed && parsed.startsWith('-') || (parsed.split('.')[1]?.length ?? 0) > props.precision || props.precision === 0 && parsed.includes('.')) {
        invalid.value = preferences.t('Masukkan angka dengan maksimal ', 'Enter a number with at most ') + props.precision + preferences.t(' desimal.', ' decimals.');
        if (native) native.value = text.value; return;
    }
    invalid.value = '';
    const canonical = parsed === '.' ? '0.' : parsed.replace(/^(-?)0+(?=\d)/, '$1');
    text.value = localNumber(canonical, props.precision, locale.value, true);
    emit('update:modelValue', typeof props.modelValue === 'number' ? canonical === '' ? '' : Number(canonical) : canonical);
    void nextTick(() => { if (!native || !active.value) return; let digits = 0, position = 0; for (; position < text.value.length && digits < significant; position++) if (text.value[position] !== group) digits++; native.setSelectionRange(position, position); });
}
function blur() {
    active.value = false; invalid.value = '';
    if (typeof props.modelValue === 'string' && props.modelValue.endsWith('.')) emit('update:modelValue', props.modelValue.slice(0, -1) || '0');
    refresh();
}
function keydown(event: KeyboardEvent) {
    const inputElement = event.target as HTMLInputElement, caret = inputElement.selectionStart ?? 0;
    if (caret !== inputElement.selectionEnd) return;
    const { group } = separators(locale.value), value = inputElement.value;
    if (event.key === 'Backspace' && caret > 1 && value[caret - 1] === group) { event.preventDefault(); input(value.slice(0, caret - 2) + value.slice(caret), caret - 2); }
    if (event.key === 'Delete' && value[caret] === group) { event.preventDefault(); input(value.slice(0, caret) + value.slice(caret + 2), caret); }
}
</script>
<template><VTextField ref="field" v-bind="{ ...$attrs, maxlength: undefined }" :model-value="text" type="text" :inputmode="precision ? 'decimal' : 'numeric'" :error-messages="invalid || String($attrs['error-messages'] ?? '')" @update:model-value="input(String($event ?? ''))" @focus="active = true" @blur="blur" @keydown="keydown" /></template>
