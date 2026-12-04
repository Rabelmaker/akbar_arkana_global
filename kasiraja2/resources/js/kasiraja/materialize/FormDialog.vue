<script setup lang="ts">
import { nextTick, useId, watch } from 'vue';
import DialogCloseBtn from './DialogCloseBtn.vue';
import {practiceActive} from '../guidedTour';
import { alertOpen } from '../alerts';
const props = withDefaults(defineProps<{
    modelValue: boolean;
    title: string;
    busy?: boolean;
    width?: number;
}>(), { busy: false, width: 600 });
const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>();
const titleId = useId();
let activator: HTMLElement | null = null;
watch(() => props.modelValue, async (open) => {
    if (open) {
        activator = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    } else {
        await nextTick();
        if (activator?.isConnected) activator.focus();
    }
});
function keepFocus(event: KeyboardEvent) {
    const card = event.currentTarget as HTMLElement;
    const focusable = Array.from(card.querySelectorAll<HTMLElement>('button, input, select, textarea, a[href], [tabindex]'))
        .filter(element => element.tabIndex >= 0 && !element.matches(':disabled') && element.getClientRects().length > 0);
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (!first || !last) return;
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}
</script>

<template>
    <VDialog :model-value="modelValue" :max-width="width" persistent :retain-focus="!alertOpen && !practiceActive" :aria-labelledby="titleId" scrollable
        @update:model-value="emit('update:modelValue', $event)">
        <VCard class="materialize-dialog" @keydown.tab="keepFocus">
            <VCardTitle class="d-flex align-center justify-space-between ga-4">
                <h2 :id="titleId" class="text-h5 font-weight-medium">{{ title }}</h2>
                <DialogCloseBtn variant="text" color="secondary" aria-label="Tutup dialog"
                    :disabled="busy" @click="emit('update:modelValue', false)" />
            </VCardTitle>
            <VCardText><slot /></VCardText>
        </VCard>
    </VDialog>
</template>
